<?php

namespace Tests\Feature;

use App\Http\Controllers\PortalClienteController;
use App\Models\Cliente;
use App\Models\PortalOfertaJumpseller;
use App\Services\JumpsellerApiService;
use App\Services\PortalOfertasJumpsellerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Mockery;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class PortalOfertasJumpsellerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.jumpseller.options.account' => 10,
            'services.jumpseller.options.primary' => 11,
            'services.jumpseller.options.secondary' => 12,
            'services.jumpseller.options.console' => 20,
            'services.jumpseller.options.ps4' => 21,
            'services.jumpseller.options.ps5' => 22,
        ]);
    }

    public function test_sincroniza_productos_variantes_precios_e_imagenes_y_quita_textos_de_preventa(): void
    {
        $api = Mockery::mock(JumpsellerApiService::class);
        $api->shouldReceive('getProductosOfertaCount')->once()->andReturn(['count' => 1]);
        $api->shouldReceive('getProductosOferta')->once()->with(100, 1)->andReturn([
            ['product' => [
                'id' => 700,
                'name' => 'Preventa: Grand Theft Auto VI Ultimate Edition',
                'status' => 'available',
                'url' => '/gta-vi',
                'images' => [['url' => 'https://cdn.example.com/gta.jpg']],
                'variants' => [[
                    'id' => 701,
                    'price' => 199900,
                    'compare_at_price' => 429900,
                    'options' => [
                        ['product_option_id' => 10, 'product_option_value_id' => 11],
                        ['product_option_id' => 20, 'product_option_value_id' => 22],
                    ],
                ]],
            ]],
        ]);

        $resultado = (new PortalOfertasJumpsellerService($api))->sincronizar();

        $this->assertSame(1, $resultado['productos']);
        $this->assertSame(1, $resultado['ofertas']);
        $this->assertDatabaseHas('portal_ofertas_jumpseller', [
            'jumpseller_product_id' => 700,
            'jumpseller_variant_id' => 701,
            'nombre' => 'Grand Theft Auto VI Ultimate Edition',
            'tipo_cuenta' => 'Primaria',
            'consola' => 'PS5',
            'precio' => 199900,
            'precio_comparacion' => 429900,
            'imagen' => 'https://cdn.example.com/gta.jpg',
            'url' => 'https://mrjuegoz.com/gta-vi?variant_id=701',
            'activo' => 1,
        ]);
    }

    public function test_los_enlaces_relativos_o_de_otro_dominio_siempre_apuntan_a_la_tienda_publica(): void
    {
        config(['portal_clientes.oferta.url_tienda' => 'https://mrjuegoz.com/ofertas']);

        $this->assertSame(
            'https://mrjuegoz.com/ea-sports-fc-27?variant_id=123',
            PortalOfertaJumpseller::urlPublica('/ea-sports-fc-27?variant_id=123')
        );
        $this->assertSame(
            'https://mrjuegoz.com/grand-theft-auto-vi?variant_id=456',
            PortalOfertaJumpseller::urlPublica('https://app.mrjuegozadmin.com/grand-theft-auto-vi?variant_id=456')
        );
    }

    public function test_un_error_de_jumpseller_conserva_la_ultima_informacion_valida(): void
    {
        PortalOfertaJumpseller::create($this->filaOferta([
            'jumpseller_product_id' => 800,
            'jumpseller_variant_id' => 801,
        ]));

        $api = Mockery::mock(JumpsellerApiService::class);
        $api->shouldReceive('getProductosOfertaCount')->once()->andThrow(new RuntimeException('Jumpseller no responde'));

        try {
            (new PortalOfertasJumpsellerService($api))->sincronizar();
            $this->fail('La sincronización debía fallar.');
        } catch (RuntimeException) {
            $this->assertDatabaseHas('portal_ofertas_jumpseller', [
                'jumpseller_product_id' => 800,
                'jumpseller_variant_id' => 801,
                'activo' => 1,
            ]);
        }
    }

    public function test_si_el_cliente_ya_tiene_gta_y_fc_muestra_varios_productos_sin_repetir_variantes(): void
    {
        $cliente = Cliente::create(['nombre' => 'Cliente ofertas']);
        PortalOfertaJumpseller::create($this->filaOferta([
            'jumpseller_product_id' => 900,
            'jumpseller_variant_id' => 901,
            'nombre' => 'Juego recomendado uno',
            'precio' => 70000,
        ]));
        PortalOfertaJumpseller::create($this->filaOferta([
            'jumpseller_product_id' => 900,
            'jumpseller_variant_id' => 902,
            'nombre' => 'Juego recomendado uno',
            'tipo_cuenta' => 'Secundaria',
            'precio' => 45000,
        ]));
        PortalOfertaJumpseller::create($this->filaOferta([
            'jumpseller_product_id' => 910,
            'jumpseller_variant_id' => 911,
            'nombre' => 'Juego recomendado dos',
            'precio' => 60000,
        ]));
        PortalOfertaJumpseller::create($this->filaOferta([
            'jumpseller_product_id' => 920,
            'jumpseller_variant_id' => 921,
            'nombre' => 'Grand Theft Auto VI',
        ]));

        $oferta = $this->ofertaPortal($cliente->id, collect([
            ['juego' => 'Grand Theft Auto VI', 'consola' => 'PS5'],
            ['juego' => 'EA SPORTS FC 27', 'consola' => 'PS5'],
        ]));

        $this->assertSame('varios', $oferta['clave']);
        $this->assertCount(2, $oferta['juegos']);
        $this->assertEqualsCanonicalizing(
            ['Juego recomendado uno', 'Juego recomendado dos'],
            $oferta['juegos']->pluck('nombre')->all()
        );
        $this->assertSame(45000, $oferta['juegos']->firstWhere('nombre', 'Juego recomendado uno')['precio']);
    }

    public function test_las_campanas_de_gta_y_fc_usan_exclusivamente_las_ofertas_guardadas(): void
    {
        $cliente = Cliente::create(['nombre' => 'Cliente campañas']);
        PortalOfertaJumpseller::create($this->filaOferta([
            'jumpseller_product_id' => 1000,
            'jumpseller_variant_id' => 1001,
            'nombre' => 'Grand Theft Auto VI Ultimate Edition',
        ]));
        PortalOfertaJumpseller::create($this->filaOferta([
            'jumpseller_product_id' => 1100,
            'jumpseller_variant_id' => 1101,
            'nombre' => 'EA SPORTS FC 27 Edición Estándar para PS4 y PS5',
        ]));

        $gta = $this->ofertaPortal($cliente->id, collect([
            ['juego' => 'Otro juego', 'consola' => 'PS5'],
        ]));

        $this->assertSame('gta', $gta['clave']);
        $this->assertStringNotContainsStringIgnoringCase('preventa', $gta['titulo']);
        $this->assertSame(['Grand Theft Auto VI Ultimate Edition'], $gta['juegos']->pluck('nombre')->all());

        $fc = $this->ofertaPortal($cliente->id, collect([
            ['juego' => 'Grand Theft Auto VI', 'consola' => 'PS5'],
        ]));

        $this->assertSame('fc27', $fc['clave']);
        $this->assertSame(
            ['EA SPORTS FC 27 Edición Estándar para PS4 y PS5'],
            $fc['juegos']->pluck('nombre')->all()
        );
    }

    private function ofertaPortal(int $clienteId, Collection $juegos): ?array
    {
        $metodo = new ReflectionMethod(PortalClienteController::class, 'ofertaPortal');
        $metodo->setAccessible(true);

        return $metodo->invoke(new PortalClienteController, $clienteId, $juegos);
    }

    private function filaOferta(array $cambios = []): array
    {
        return array_merge([
            'jumpseller_product_id' => 1,
            'jumpseller_variant_id' => 1,
            'nombre' => 'Oferta guardada',
            'imagen' => 'https://cdn.example.com/juego.jpg',
            'tipo_cuenta' => 'Primaria',
            'consola' => 'PS5',
            'precio' => 50000,
            'precio_comparacion' => 100000,
            'url' => 'https://mrjuegoz.com/juego',
            'activo' => true,
            'sincronizado_at' => now(),
        ], $cambios);
    }
}
