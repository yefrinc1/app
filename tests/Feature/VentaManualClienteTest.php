<?php

namespace Tests\Feature;

use App\Http\Controllers\VentasController;
use App\Models\Cliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

class VentaManualClienteTest extends TestCase
{
    use RefreshDatabase;

    public function test_seleccionar_un_cliente_existente_no_crea_una_copia(): void
    {
        $cliente = Cliente::create([
            'nombre' => 'Cliente existente',
            'codigo_pais' => '57',
            'telefono' => '3001234567',
        ]);

        $resuelto = $this->resolver([
            'cliente_id' => $cliente->id,
            'cliente_nuevo' => ['nombre' => 'No debe crearse'],
        ]);

        $this->assertTrue($cliente->is($resuelto));
        $this->assertDatabaseCount('clientes', 1);
        $this->assertDatabaseMissing('clientes', ['nombre' => 'No debe crearse']);
    }

    public function test_cliente_nuevo_se_crea_y_reutiliza_si_ya_existe_el_contacto(): void
    {
        $datos = [
            'cliente_id' => null,
            'cliente_nuevo' => [
                'nombre' => 'Cliente nuevo',
                'codigo_pais' => '57',
                'telefono' => '3017654321',
                'usuario' => null,
                'email' => null,
                'notas' => null,
            ],
        ];

        $primero = $this->resolver($datos);
        $segundo = $this->resolver($datos);

        $this->assertTrue($primero->is($segundo));
        $this->assertDatabaseCount('clientes', 1);
    }

    private function resolver(array $datos): Cliente
    {
        $metodo = new ReflectionMethod(VentasController::class, 'resolverClienteVenta');
        $metodo->setAccessible(true);

        return $metodo->invoke(new VentasController, $datos);
    }
}
