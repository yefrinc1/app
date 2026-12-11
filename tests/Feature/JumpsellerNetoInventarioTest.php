<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\PagoLiquidacion;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class JumpsellerNetoInventarioTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_pedido_del_webhook_no_genera_inventario_sin_registro_neto(): void
    {
        [$usuario, $pedido] = $this->pedidoWebhook();

        $this->actingAs($usuario)
            ->from(route('pedidos.show', $pedido))
            ->post(route('pedidos.generar-entregas', $pedido))
            ->assertSessionHasErrors('pago');

        $this->assertDatabaseCount('pedido_entregas', 0);
        $this->assertNull($pedido->fresh()->inventario_intentado_at);
    }

    public function test_con_el_neto_registrado_si_permite_intentar_generar(): void
    {
        [$usuario, $pedido] = $this->pedidoWebhook();
        $pago = $pedido->pagos()->firstOrFail();

        PagoLiquidacion::create([
            'pedido_pago_id' => $pago->id,
            'valor_bruto' => 50000,
            'comision' => 0,
            'retencion' => 0,
            'otros_descuentos' => 0,
            'valor_neto' => 50000,
            'fecha_liquidacion' => now(),
            'registrado_por' => $usuario->id,
        ]);

        $this->actingAs($usuario)
            ->from(route('pedidos.show', $pedido))
            ->post(route('pedidos.generar-entregas', $pedido))
            ->assertSessionHasNoErrors();
    }

    /**
     * @return array{0: User, 1: Pedido}
     */
    private function pedidoWebhook(): array
    {
        $usuario = User::factory()->create();
        $usuario->givePermissionTo(Permission::findOrCreate('pedidos.entregar', 'web'));
        $cliente = Cliente::create(['nombre' => 'Cliente Jumpseller']);

        $pedido = Pedido::create([
            'cliente_id' => $cliente->id,
            'canal_venta' => 'jumpseller',
            'jumpseller_order_id' => 98765,
            'jumpseller_store_code' => 'mrjuegoz',
            'moneda' => 'COP',
            'subtotal' => 50000,
            'total' => 50000,
            'estado_pago' => 'pagado',
            'estado_financiero' => 'pagado',
            'estado_entrega' => 'pendiente',
            'estado' => 'en_proceso',
            'creado_por' => $usuario->id,
        ]);
        $pedido->update(['codigo' => 'PED-JS-'.$pedido->id]);
        $pedido->detalles()->create([
            'juego' => 'EA SPORTS FC 27',
            'tipo_cuenta' => 'Primaria',
            'consola' => 'PS5',
            'cantidad' => 1,
            'precio_unitario' => 50000,
            'subtotal' => 50000,
        ]);
        $pedido->pagos()->create([
            'metodo_pago' => 'Mercado Pago',
            'valor_bruto' => 50000,
            'moneda' => 'COP',
            'estado' => 'aprobado',
            'registrado_por' => $usuario->id,
            'aprobado_por' => $usuario->id,
            'aprobado_at' => now(),
        ]);

        return [$usuario, $pedido->fresh(['pagos', 'detalles'])];
    }
}
