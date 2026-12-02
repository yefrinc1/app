<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PedidoClienteUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_permite_cambiar_el_cliente_antes_de_generar_inventario(): void
    {
        [$usuario, $pedido] = $this->escenario();
        $clienteNuevo = Cliente::create([
            'nombre' => 'Cliente correcto',
            'telefono' => '3001112233',
            'email' => 'correcto@example.com',
        ]);

        $this->actingAs($usuario)
            ->from(route('pedidos.show', $pedido))
            ->patch(route('pedidos.cliente.update', $pedido), [
                'cliente_id' => $clienteNuevo->id,
                'cliente_actual_id' => $pedido->cliente_id,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('pedidos.show', $pedido));

        $this->assertDatabaseHas('pedidos', [
            'id' => $pedido->id,
            'cliente_id' => $clienteNuevo->id,
        ]);
        $this->assertDatabaseHas('pedido_historial', [
            'pedido_id' => $pedido->id,
            'evento' => 'cliente_cambiado',
        ]);
    }

    public function test_bloquea_la_correccion_si_ya_se_genero_inventario(): void
    {
        [$usuario, $pedido] = $this->escenario();
        $clienteNuevo = Cliente::create([
            'nombre' => 'Cliente que no debe asignarse',
            'telefono' => '3009998877',
        ]);
        $pedido->detalles()->create([
            'juego' => 'Juego de prueba',
            'tipo_cuenta' => 'Primaria',
            'consola' => 'PS5',
            'cantidad' => 1,
            'precio_unitario' => 99900,
            'subtotal' => 99900,
            'cantidad_generada' => 1,
            'estado' => 'generado',
        ]);

        $this->actingAs($usuario)
            ->from(route('pedidos.show', $pedido))
            ->patch(route('pedidos.cliente.update', $pedido), [
                'cliente_id' => $clienteNuevo->id,
                'cliente_actual_id' => $pedido->cliente_id,
            ])
            ->assertSessionHasErrors('cliente')
            ->assertRedirect(route('pedidos.show', $pedido));

        $this->assertDatabaseHas('pedidos', [
            'id' => $pedido->id,
            'cliente_id' => $pedido->cliente_id,
        ]);
    }

    public function test_permite_crear_un_cliente_y_asignarlo_al_pedido(): void
    {
        [$usuario, $pedido] = $this->escenario();

        $this->actingAs($usuario)
            ->from(route('pedidos.show', $pedido))
            ->post(route('pedidos.cliente.store', $pedido), [
                'cliente_actual_id' => $pedido->cliente_id,
                'nombre' => 'Cliente creado desde pedido',
                'codigo_pais' => '+57',
                'telefono' => '300 555 6677',
                'usuario' => '@cliente_nuevo',
                'email' => 'NUEVO@EXAMPLE.COM',
                'notas' => 'Creado al corregir el pedido.',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('pedidos.show', $pedido));

        $clienteNuevo = Cliente::where('email', 'nuevo@example.com')->firstOrFail();
        $this->assertDatabaseHas('pedidos', [
            'id' => $pedido->id,
            'cliente_id' => $clienteNuevo->id,
        ]);
        $this->assertDatabaseHas('clientes', [
            'id' => $clienteNuevo->id,
            'codigo_pais' => '57',
            'telefono' => '3005556677',
            'usuario' => 'cliente_nuevo',
        ]);
        $this->assertDatabaseHas('pedido_historial', [
            'pedido_id' => $pedido->id,
            'evento' => 'cliente_creado_y_asignado',
        ]);
    }

    private function escenario(): array
    {
        $usuario = User::factory()->create();
        $permiso = Permission::findOrCreate('clientes.editar', 'web');
        $usuario->givePermissionTo($permiso);
        $cliente = Cliente::create([
            'nombre' => 'Cliente original',
            'telefono' => '3000000000',
        ]);
        $pedido = Pedido::create([
            'cliente_id' => $cliente->id,
            'canal_venta' => 'manual',
            'moneda' => 'COP',
            'estado' => 'pendiente',
            'creado_por' => $usuario->id,
        ]);
        $pedido->update(['codigo' => 'PED-TEST-'.$pedido->id]);

        return [$usuario, $pedido];
    }
}
