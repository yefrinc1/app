<?php

namespace Tests\Feature;

use App\Models\CorreoGlobales;
use App\Models\CorreoJuego;
use App\Models\CorreoMadre;
use App\Models\Movimientos;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MovimientoCargaMadresTest extends TestCase
{
    use RefreshDatabase;

    public function test_lista_madres_con_hijos_sin_juego_aunque_el_cupo_este_lleno(): void
    {
        $usuario = $this->usuarioMovimientos();

        $pendiente = $this->madre('pendiente@example.com', 10, 42000);
        $this->hijo($pendiente, 'hijo-pendiente@example.com');

        $cupoLleno = $this->madre('ocupada@example.com', 20, 84000);
        $cupoLleno->update(['disponible' => 0]);
        foreach (range(1, 6) as $indice) {
            $this->hijo($cupoLleno, "hijo-ocupada-{$indice}@example.com");
        }

        $completa = $this->madre('completa@example.com', 15, 63000);
        $this->hijo($completa, 'hijo-completo@example.com', 'EA SPORTS FC 27');

        $this->madre('vacia@example.com', 5, 21000);

        $this->actingAs($usuario)
            ->getJson(route('movimientos.madres.buscar'))
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['id' => $pendiente->id, 'correo' => 'pendiente@example.com', 'hijos_sin_juego' => 1])
            ->assertJsonFragment(['id' => $cupoLleno->id, 'correo' => 'ocupada@example.com', 'hijos_sin_juego' => 6])
            ->assertJsonMissing(['correo' => 'completa@example.com'])
            ->assertJsonMissing(['correo' => 'vacia@example.com']);
    }

    public function test_crea_un_egreso_y_carga_los_saldos_de_varias_madres_en_una_sola_operacion(): void
    {
        $usuario = $this->usuarioMovimientos();
        $madreUno = $this->madre('madre1@example.com', 10, 42000);
        $madreDos = $this->madre('madre2@example.com', 5, 21000, 'TRY');

        $this->actingAs($usuario)
            ->post(route('movimientos.store'), [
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

    private function usuarioMovimientos(): User
    {
        $usuario = User::factory()->create();
        Permission::firstOrCreate(['name' => 'finanzas.movimientos', 'guard_name' => 'web']);
        $usuario->givePermissionTo('finanzas.movimientos');

        return $usuario;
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

    private function hijo(CorreoMadre $madre, string $correo, ?string $juego = null): CorreoJuego
    {
        $correoGlobal = CorreoGlobales::create(['correo' => $correo, 'disponible' => 0]);

        return CorreoJuego::create([
            'id_correo_madre' => $madre->id,
            'id_correo_globales' => $correoGlobal->id,
            'juego' => $juego,
            'correo' => $correo,
            'contrasena' => 'clave-hijo',
            'fecha_nacimiento' => '2001-01-01',
            'disponible' => 1,
        ]);
    }
}
