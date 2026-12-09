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

    public function test_una_cuenta_secundaria_puede_generar_un_codigo_por_dia(): void
    {
        $usuario = User::factory()->create();
        $cliente = Cliente::create(['nombre' => 'Cliente secundaria']);
        $correoJuego = $this->crearCorreoJuego();
        $venta = Ventas::create([
            'cliente_id' => $cliente->id,
            'id_correo_juego' => $correoJuego->id,
            'cliente' => 'Cliente secundaria',
            'tipo_cuenta' => 'Secundaria',
            'consola' => 'PS5',
            'precio' => 30000,
            'moneda' => 'COP',
            'medio_pago' => 'Efectivo',
            'id_usuario' => $usuario->id,
        ]);

        foreach (['111111', '222222'] as $codigo) {
            CodigoVerificacion::create([
                'id_correo_juego' => $correoJuego->id,
                'codigo' => $codigo,
                'disponible' => 1,
                'respaldo' => 0,
            ]);
        }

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

    private function crearCorreoJuego(): CorreoJuego
    {
        $globalId = DB::table('correo_globales')->insertGetId([
            'correo' => 'secundaria-global@example.com',
            'disponible' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return CorreoJuego::create([
            'id_correo_globales' => $globalId,
            'juego' => 'Juego secundario',
            'correo' => 'secundaria@example.com',
            'contrasena' => 'secreta',
            'fecha_nacimiento' => '2001-01-01',
            'primaria_ps4' => 2,
            'primaria_ps5' => 2,
            'secundaria' => 1,
            'disponible' => 0,
        ]);
    }
}
