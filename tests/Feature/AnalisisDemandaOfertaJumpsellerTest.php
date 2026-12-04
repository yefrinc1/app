<?php

namespace Tests\Feature;

use App\Models\CorreoGlobales;
use App\Models\CorreoJuego;
use App\Models\User;
use App\Models\Ventas;
use App\Services\JumpsellerApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AnalisisDemandaOfertaJumpsellerTest extends TestCase
{
    use RefreshDatabase;

    public function test_filtra_el_analisis_por_los_productos_en_oferta_en_jumpseller(): void
    {
        $usuario = User::factory()->create();
        $usuario->givePermissionTo(Permission::findOrCreate('inventario.analisis.ver', 'web'));
        $global = CorreoGlobales::create(['correo' => 'global-ofertas@example.com']);

        $this->crearVenta($global->id, $usuario->id, 'Juego en oferta');
        $this->crearVenta($global->id, $usuario->id, 'Juego a precio normal');

        $jumpseller = Mockery::mock(JumpsellerApiService::class);
        $jumpseller->shouldReceive('getProductosOfertaCount')->once()->andReturn(['count' => 1]);
        $jumpseller->shouldReceive('getProductosOferta')->once()->with(100, 1)->andReturn([
            ['product' => ['id' => 501, 'name' => '  JUEGO EN OFERTA  ']],
        ]);
        $this->app->instance(JumpsellerApiService::class, $jumpseller);
        Cache::flush();

        $this->actingAs($usuario)
            ->get(route('inventario.analisis.index', ['oferta_jumpseller' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->component('Inventario/AnalisisDemanda')
                ->where('filtros.oferta_jumpseller', true)
                ->where('ofertasError', null)
                ->has('resultados.data', 1)
                ->where('resultados.data.0.juego', 'Juego en oferta')
                ->where('resultados.data.0.en_oferta_jumpseller', true)
                ->where('resumen.juegos', 1));
    }

    private function crearVenta(int $globalId, int $usuarioId, string $juego): void
    {
        $correoJuego = CorreoJuego::create([
            'id_correo_globales' => $globalId,
            'juego' => $juego,
            'correo' => str_replace(' ', '-', strtolower($juego)).'@example.com',
            'contrasena' => 'secreta',
            'fecha_nacimiento' => '2001-01-01 00:00:00',
            'primaria_ps4' => 2,
            'primaria_ps5' => 2,
            'secundaria' => 1,
            'disponible' => 1,
        ]);

        Ventas::create([
            'id_correo_juego' => $correoJuego->id,
            'cliente' => 'cliente.prueba',
            'tipo_cuenta' => 'Primaria',
            'consola' => 'PS5',
            'precio' => 50000,
            'moneda' => 'COP',
            'medio_pago' => 'Efectivo',
            'id_usuario' => $usuarioId,
        ]);
    }
}
