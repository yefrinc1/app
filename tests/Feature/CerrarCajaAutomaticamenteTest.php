<?php

namespace Tests\Feature;

use App\Models\CierreCaja;
use App\Models\Movimientos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CerrarCajaAutomaticamenteTest extends TestCase
{
    use RefreshDatabase;

    public function test_crea_el_cierre_una_sola_vez_con_los_movimientos_del_dia(): void
    {
        CierreCaja::create([
            'fecha' => '2026-11-30',
            'saldo_inicial' => 0,
            'ingresos' => 1000,
            'egresos' => 0,
            'saldo_final' => 1000,
        ]);

        $this->movimiento('Ingreso', 500, '2026-12-01 10:00:00');
        $this->movimiento('Egreso', 100, '2026-12-01 11:00:00');
        $this->movimiento('Retiro Utilidades', 50, '2026-12-01 12:00:00');

        $this->artisan('caja:cerrar-automaticamente', ['--fecha' => '2026-12-01'])
            ->expectsOutputToContain('Cierre de caja creado')
            ->assertSuccessful();

        $this->assertDatabaseHas('cierre_cajas', [
            'fecha' => '2026-12-01',
            'saldo_inicial' => 1000,
            'ingresos' => 500,
            'egresos' => 100,
            'saldo_final' => 1350,
        ]);

        $this->artisan('caja:cerrar-automaticamente', ['--fecha' => '2026-12-01'])
            ->expectsOutputToContain('Ya existe el cierre')
            ->assertSuccessful();

        $this->assertSame(1, CierreCaja::whereDate('fecha', '2026-12-01')->count());
    }

    private function movimiento(string $tipo, int $valor, string $fecha): void
    {
        $movimiento = Movimientos::create([
            'tipo' => $tipo,
            'descripcion' => 'Movimiento de prueba',
            'valor' => $valor,
        ]);
        $movimiento->forceFill(['created_at' => $fecha, 'updated_at' => $fecha])->saveQuietly();
    }
}
