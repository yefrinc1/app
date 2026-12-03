<?php

namespace Tests\Feature;

use App\Models\CorreoJuego;
use App\Services\JumpsellerAgotadoService;
use App\Services\JumpsellerApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class JumpsellerAgotadoServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_modifica_el_precio_de_una_primaria_si_el_producto_esta_en_oferta(): void
    {
        config([
            'services.jumpseller.offers_category_id' => 99,
            'services.jumpseller.options' => $this->opciones(),
        ]);

        $api = Mockery::mock(JumpsellerApiService::class);
        $api->shouldReceive('searchProductos')->once()->andReturn([
            ['product' => ['id' => 123, 'name' => 'Juego en oferta']],
        ]);
        $api->shouldReceive('getProductoId')->once()->with(123)->andReturn([
            'product' => [
                'categories' => [['id' => 99]],
                'variants' => [],
            ],
        ]);
        $api->shouldNotReceive('updateProducto');

        (new JumpsellerAgotadoService($api))
            ->sincronizarSiAgotado('Juego en oferta', 'Primaria', 'PS5');

        $this->assertDatabaseHas('notificaciones', [
            'juego' => 'Juego en oferta',
            'tipo' => 'agotado_juego',
        ]);
    }

    public function test_no_elimina_secundaria_si_aun_hay_inventario_en_la_otra_consola(): void
    {
        $correoGlobalId = DB::table('correo_globales')->insertGetId([
            'correo' => 'global@example.com',
            'disponible' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        CorreoJuego::create([
            'id_correo_globales' => $correoGlobalId,
            'juego' => 'Juego secundario',
            'correo' => 'juego@example.com',
            'contrasena' => 'secreta',
            'fecha_nacimiento' => now(),
            'primaria_ps4' => 0,
            'primaria_ps5' => 2,
            'secundaria' => 0,
            'disponible' => 1,
        ]);

        $api = Mockery::mock(JumpsellerApiService::class);
        $api->shouldNotReceive('searchProductos');
        $api->shouldNotReceive('deleteProductoOptionValue');

        (new JumpsellerAgotadoService($api))
            ->sincronizarSiAgotado('Juego secundario', 'Secundaria', 'PS4');

        $this->assertDatabaseCount('notificaciones', 0);
    }

    public function test_no_modifica_precio_si_falta_la_configuracion_de_ofertas(): void
    {
        config([
            'services.jumpseller.offers_category_id' => null,
            'services.jumpseller.options' => $this->opciones(),
        ]);

        $api = Mockery::mock(JumpsellerApiService::class);
        $api->shouldReceive('searchProductos')->once()->andReturn([
            ['product' => ['id' => 456, 'name' => 'Juego protegido']],
        ]);
        $api->shouldReceive('getProductoId')->once()->andReturn([
            'product' => ['categories' => [], 'variants' => []],
        ]);
        $api->shouldNotReceive('updateProducto');

        (new JumpsellerAgotadoService($api))
            ->sincronizarSiAgotado('Juego protegido', 'Primaria', 'PS4');

        $this->assertDatabaseHas('notificaciones', [
            'juego' => 'Juego protegido',
            'tipo' => 'agotado_juego',
        ]);
    }

    private function opciones(): array
    {
        return [
            'account' => 10,
            'primary' => 11,
            'secondary' => 12,
            'console' => 20,
            'ps4' => 21,
            'ps5' => 22,
        ];
    }
}
