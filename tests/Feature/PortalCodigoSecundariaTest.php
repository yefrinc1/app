<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\CodigoVerificacion;
use App\Models\CorreoJuego;
use App\Models\User;
use App\Models\Ventas;
use App\Services\PortalCodigoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PortalCodigoSecundariaTest extends TestCase
{
    use RefreshDatabase;

    public function test_una_cuenta_secundaria_no_puede_generar_codigo_en_ayuda_del_candado(): void
    {
        $usuario = User::factory()->create();
        $cliente = Cliente::create(['nombre' => 'Cliente secundaria']);
        $venta = $this->crearVenta($cliente, $usuario, 'Secundaria', 'secundaria@example.com');
        $this->crearCodigos($venta->id_correo_juego, ['111111', '222222']);

        $servicio = app(PortalCodigoService::class);
        $estado = $servicio->estado($cliente->id, 'historica', $venta->id, 'activa');

        $this->assertFalse($estado['permite_codigo']);
        $this->assertFalse($estado['puede_solicitar']);

        try {
            $servicio->solicitar($cliente->id, $usuario->id, 'historica', $venta->id, '127.0.0.1', 'Prueba');
            $this->fail('La cuenta secundaria no debía generar un código.');
        } catch (ValidationException $excepcion) {
            $this->assertSame(
                'Este tipo de cuenta no permite generar códigos de verificación.',
                $excepcion->errors()['codigo'][0]
            );
        }
    }

    public function test_una_cuenta_primaria_si_puede_generar_un_codigo_por_dia(): void
    {
        $usuario = User::factory()->create();
        $cliente = Cliente::create(['nombre' => 'Cliente primaria']);
        $venta = $this->crearVenta($cliente, $usuario, 'Primaria', 'primaria@example.com');
        $this->crearCodigos($venta->id_correo_juego, ['111111', '222222']);

        $servicio = app(PortalCodigoService::class);
        $estadoInicial = $servicio->estado($cliente->id, 'historica', $venta->id, 'activa');

        $this->assertTrue($estadoInicial['permite_codigo']);
        $this->assertTrue($estadoInicial['puede_solicitar']);

        $solicitud = $servicio->solicitar(
            $cliente->id,
            $usuario->id,
            'historica',
            $venta->id,
            '127.0.0.1',
            'Prueba'
        );

        $this->assertSame('111111', $solicitud->codigo);
        $this->assertFalse($servicio->estado($cliente->id, 'historica', $venta->id, 'activa')['puede_solicitar']);
        $this->assertDatabaseHas('codigo_verificacion', ['codigo' => '222222', 'disponible' => 1]);

        $this->expectException(ValidationException::class);
        $servicio->solicitar($cliente->id, $usuario->id, 'historica', $venta->id, null, null);
    }

    private function crearVenta(Cliente $cliente, User $usuario, string $tipoCuenta, string $correo): Ventas
    {
        $correoJuego = $this->crearCorreoJuego($correo);

        return Ventas::create([
            'cliente_id' => $cliente->id,
            'id_correo_juego' => $correoJuego->id,
            'cliente' => $cliente->nombre,
            'tipo_cuenta' => $tipoCuenta,
            'consola' => 'PS5',
            'precio' => 30000,
            'moneda' => 'COP',
            'medio_pago' => 'Efectivo',
            'id_usuario' => $usuario->id,
        ]);
    }

    private function crearCodigos(int $correoJuegoId, array $codigos): void
    {
        foreach ($codigos as $codigo) {
            CodigoVerificacion::create([
                'id_correo_juego' => $correoJuegoId,
                'codigo' => $codigo,
                'disponible' => 1,
                'respaldo' => 0,
            ]);
        }
    }

    private function crearCorreoJuego(string $correo): CorreoJuego
    {
        $globalId = DB::table('correo_globales')->insertGetId([
            'correo' => 'global-'.$correo,
            'disponible' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return CorreoJuego::create([
            'id_correo_globales' => $globalId,
            'juego' => 'Juego portal',
            'correo' => $correo,
            'contrasena' => 'secreta',
            'fecha_nacimiento' => '2001-01-01',
            'primaria_ps4' => 2,
            'primaria_ps5' => 2,
            'secundaria' => $correo === 'secundaria@example.com' ? 1 : 0,
            'disponible' => 0,
        ]);
    }
}
