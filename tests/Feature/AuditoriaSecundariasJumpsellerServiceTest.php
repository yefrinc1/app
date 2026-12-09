<?php

namespace Tests\Feature;

use App\Models\CorreoJuego;
use App\Services\AuditoriaSecundariasJumpsellerService;
use App\Services\JumpsellerApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;

class AuditoriaSecundariasJumpsellerServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config()->set('services.jumpseller.options', [
            'account' => 10,
            'primary' => 11,
            'secondary' => 12,
            'console' => 20,
            'ps4' => 21,
            'ps5' => 22,
        ]);
    }

    public function test_detecta_secundarias_que_se_deben_agregar_y_quitar_en_jumpseller(): void
    {
        $this->crearCuenta('Juego para agregar', 2, 2, 0);
        $this->crearCuenta('Juego correcto', 2, 2, 0);
        $this->crearCuenta('Juego sin ambas primarias', 2, 1, 0);

        $this->mock(JumpsellerApiService::class, function (MockInterface $mock) {
            $mock->shouldReceive('getProudctoAllCount')->once()->andReturn(['count' => 5]);
            $mock->shouldReceive('getProductoAll')->once()->with(100, 1)->andReturn([
                $this->producto(1, 'Juego para agregar', false),
                $this->producto(2, 'Juego para quitar', true),
                $this->producto(3, 'Juego correcto', true),
                $this->producto(4, 'Juego sin ambas primarias', false),
                $this->producto(5, 'Juego solo secundaria', true, false),
            ]);
        });

        $resultado = app(AuditoriaSecundariasJumpsellerService::class)->analizar(true);
        $filas = $resultado['filas']->keyBy('juego');

        $this->assertSame('agregar_secundaria', $filas['Juego para agregar']['estado']);
        $this->assertSame(1, $filas['Juego para agregar']['secundarias_disponibles']);
        $this->assertSame('quitar_secundaria', $filas['Juego para quitar']['estado']);
        $this->assertSame(0, $filas['Juego para quitar']['secundarias_disponibles']);
        $this->assertSame('quitar_secundaria', $filas['Juego solo secundaria']['estado']);
        $this->assertSame('correcto', $filas['Juego correcto']['estado']);
        $this->assertSame('correcto', $filas['Juego sin ambas primarias']['estado']);
        $this->assertSame(0, $filas['Juego sin ambas primarias']['secundarias_disponibles']);
        $this->assertSame(1, $resultado['resumen']['agregar']);
        $this->assertSame(2, $resultado['resumen']['quitar']);
    }

    private function crearCuenta(string $juego, int $ps4, int $ps5, int $secundaria): void
    {
        $globalId = DB::table('correo_globales')->insertGetId([
            'correo' => str($juego)->slug().'-'.str()->random(5).'@example.com',
            'disponible' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        CorreoJuego::create([
            'id_correo_globales' => $globalId,
            'juego' => $juego,
            'correo' => 'juego-'.$globalId.'@example.com',
            'contrasena' => 'secreto',
            'fecha_nacimiento' => '2001-01-01',
            'primaria_ps4' => $ps4,
            'primaria_ps5' => $ps5,
            'secundaria' => $secundaria,
            'disponible' => 1,
        ]);
    }

    private function producto(int $id, string $nombre, bool $secundaria, bool $primaria = true): array
    {
        $variantes = $primaria ? [[
            'id' => $id * 10,
            'options' => [['product_option_id' => 10, 'product_option_value_id' => 11]],
        ]] : [];
        if ($secundaria) {
            $variantes[] = [
                'id' => $id * 10 + 1,
                'options' => [['product_option_id' => 10, 'product_option_value_id' => 12]],
            ];
        }

        return ['product' => [
            'id' => $id,
            'name' => $nombre,
            'status' => 'available',
            'url' => '/'.$id,
            'images' => [],
            'variants' => $variantes,
        ]];
    }
}
