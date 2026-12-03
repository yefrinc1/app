<?php

namespace Tests\Feature;

use App\Http\Controllers\ProductosJumpsellerActividadController;
use App\Models\User;
use App\Services\JumpsellerApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use ReflectionMethod;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProductosJumpsellerActividadTest extends TestCase
{
    use RefreshDatabase;

    public function test_clasifica_un_producto_por_su_historial_de_ventas(): void
    {
        $metodo = new ReflectionMethod(ProductosJumpsellerActividadController::class, 'mapearProducto');
        $metodo->setAccessible(true);

        $producto = $metodo->invoke(new ProductosJumpsellerActividadController, [
            'product' => [
                'id' => 45,
                'name' => 'Juego de Prueba',
                'status' => 'available',
                'price' => 99900,
                'images' => [['url' => 'https://example.com/juego.jpg']],
            ],
        ], ['juego de prueba' => 3]);

        $this->assertSame(45, $producto['id']);
        $this->assertSame(3, $producto['ventas']);
        $this->assertSame('available', $producto['estado']);
    }

    public function test_desactiva_los_seleccionados_sin_eliminarlos(): void
    {
        $usuario = User::factory()->create();
        $usuario->givePermissionTo(Permission::findOrCreate('integraciones.productos.desactivar', 'web'));

        $api = Mockery::mock(JumpsellerApiService::class);
        $api->shouldReceive('updateProducto')->once()->with(101, [
            'product' => ['status' => 'disabled'],
        ])->andReturn(['product' => ['id' => 101, 'status' => 'disabled']]);
        $api->shouldReceive('updateProducto')->once()->with(102, [
            'product' => ['status' => 'disabled'],
        ])->andReturn(['product' => ['id' => 102, 'status' => 'disabled']]);
        $this->app->instance(JumpsellerApiService::class, $api);

        $respuesta = $this->actingAs($usuario)
            ->from(route('productos-jumpseller.actividad'))
            ->patch(route('productos-jumpseller.desactivar'), ['ids' => [101, 102]]);

        $respuesta->assertRedirect(route('productos-jumpseller.actividad'))
            ->assertSessionHas('tipo', 'success');
    }

    public function test_muestra_el_catalogo_y_marca_como_nunca_vendidos_los_que_no_tienen_ventas(): void
    {
        $usuario = User::factory()->create();
        $usuario->givePermissionTo(Permission::findOrCreate('integraciones.productos.desactivar', 'web'));

        $api = Mockery::mock(JumpsellerApiService::class);
        $api->shouldReceive('getProudctoAllCount')->once()->andReturn(['count' => 2]);
        $api->shouldReceive('getProductoAll')->once()->with(100, 1)->andReturn([
            ['product' => ['id' => 2, 'name' => 'Juego B', 'status' => 'disabled', 'images' => []]],
            ['product' => ['id' => 1, 'name' => 'Juego A', 'status' => 'available', 'images' => []]],
        ]);
        $this->app->instance(JumpsellerApiService::class, $api);

        $this->actingAs($usuario)
            ->get(route('productos-jumpseller.actividad'))
            ->assertOk()
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->component('ProductosJumpseller/Actividad')
                ->where('resumen.total', 2)
                ->where('resumen.sin_ventas', 2)
                ->where('productos.0.nombre', 'Juego A')
                ->where('productos.0.ventas', 0));
    }
}
