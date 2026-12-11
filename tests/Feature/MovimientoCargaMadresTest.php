<?php

namespace Tests\Feature;

use App\Models\CorreoGlobales;
use App\Models\CorreoMadre;
use App\Models\Movimientos;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MovimientoCargaMadresTest extends TestCase
{
    use RefreshDatabase;

    public function test_crea_un_egreso_y_carga_los_saldos_de_varias_madres_en_una_sola_operacion(): void
    {
        $usuario = User::factory()->create();
        Permission::firstOrCreate(['name' => 'finanzas.movimientos', 'guard_name' => 'web']);
        $usuario->givePermissionTo('finanzas.movimientos');

        $madreUno = $this->madre('madre1@example.com', 10, 42000);
        $madreDos = $this->madre('madre2@example.com', 5, 21000, 'TRY');
        $this->madre('ocupada@example.com', 20, 84000)->update(['disponible' => 0]);

        $this->actingAs($usuario)
            ->getJson(route('movimientos.madres.buscar'))
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['id' => $madreUno->id, 'correo' => 'madre1@example.com', 'moneda_saldo' => 'USD'])
            ->assertJsonFragment(['id' => $madreDos->id, 'correo' => 'madre2@example.com', 'moneda_saldo' => 'TRY'])
            ->assertJsonMissing(['correo' => 'ocupada@example.com']);

        $this->post(route('movimientos.store'), [
            'tipo' => 'Egreso',
            'descripcion' => 'Compra',
            'valor' => 1,
            'observaciones' => 'Compra conjunta de saldo',
            'cargar_saldo_madres' => true,
            'cargas_madres' => [
                ['madre_id' => $madreUno->id, 'saldo_moneda' => 100.50, 'saldo_cop' => 420000],
                ['madre_id' => $madreDos->id, 'saldo_moneda' => 50, 'saldo_cop' => 210000],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(110.5, (float) $madreUno->fresh()->saldo_usd);
        $this->assertSame(462000, (int) $madreUno->fresh()->saldo_cop);
        $this->assertSame('USD', $madreUno->fresh()->moneda_saldo);
        $this->assertSame(55.0, (float) $madreDos->fresh()->saldo_usd);
        $this->assertSame(231000, (int) $madreDos->fresh()->saldo_cop);
        $this->assertSame('TRY', $madreDos->fresh()->moneda_saldo);

        $movimiento = Movimientos::sole();
        $this->assertSame('Egreso', $movimiento->tipo);
        $this->assertSame(630000, (int) $movimiento->valor);
        $this->assertSame('Compra', $movimiento->descripcion);
        $this->assertStringStartsWith('Compra saldo 2 madres · 100.5 USD + 50 TRY · $630.000', $movimiento->observaciones);
        $this->assertStringContainsString("#{$madreUno->id} +100.5 USD / +$420.000", $movimiento->observaciones);
        $this->assertStringContainsString("#{$madreDos->id} +50 TRY / +$210.000", $movimiento->observaciones);
    }

    private function madre(string $correo, float $saldoUsd, int $saldoCop, string $moneda = 'USD'): CorreoMadre
    {
        $correoGlobal = CorreoGlobales::create(['correo' => $correo, 'disponible' => 0]);

        return CorreoMadre::create([
            'correo' => $correo,
            'contrasena' => 'contrasena-segura',
            'id_correo_globales' => $correoGlobal->id,
            'saldo_usd' => $saldoUsd,
            'moneda_saldo' => $moneda,
            'saldo_cop' => $saldoCop,
            'fecha_nacimiento' => '2001-01-01',
            'disponible' => 1,
        ]);
    }
}
