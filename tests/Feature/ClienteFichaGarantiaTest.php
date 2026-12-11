<?php

namespace Tests\Feature;

use App\Http\Controllers\ClientePedidoController;
use App\Models\Cliente;
use App\Models\CorreoJuego;
use App\Models\InstalacionEvidencia;
use App\Models\Pedido;
use App\Models\PedidoEntrega;
use App\Models\User;
use App\Models\Ventas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tests\TestCase;

class ClienteFichaGarantiaTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_ficha_marca_garantia_activa_pendiente_y_anterior(): void
    {
        $usuario = User::factory()->create();
        $cliente = Cliente::create(['nombre' => 'Cliente ficha']);

        $pedidoActivo = $this->pedidoConEntrega($cliente, $usuario, 'FC 27');
        InstalacionEvidencia::create([
            'cliente_id' => $cliente->id,
            'pedido_entrega_id' => $pedidoActivo['entrega']->id,
            'tipo_archivo' => 'imagen',
            'archivo_path' => 'evidencias/activa.jpg',
            'nombre_original' => 'activa.jpg',
            'mime_type' => 'image/jpeg',
            'tamano_bytes' => 100,
            'estado' => 'aprobada',
            'declaracion_aceptada' => true,
            'enviado_at' => now(),
        ]);

        $this->pedidoConEntrega($cliente, $usuario, 'GTA V');

        Ventas::create([
            'cliente_id' => $cliente->id,
            'id_correo_juego' => $this->crearCorreoJuego('FIFA 21')->id,
            'cliente' => 'Cliente ficha',
            'tipo_cuenta' => 'Primaria',
            'consola' => 'PS5',
            'precio' => 40000,
            'moneda' => 'COP',
            'medio_pago' => 'Efectivo',
            'id_usuario' => $usuario->id,
        ]);

        $juegos = $this->juegosComprados($cliente);

        $this->assertSame('activa', $this->juego($juegos, 'FC 27')['garantia_estado']);
        $this->assertSame('pendiente', $this->juego($juegos, 'GTA V')['garantia_estado']);
        $this->assertSame('antigua', $this->juego($juegos, 'FIFA 21')['garantia_estado']);
    }

    /**
     * @return array{pedido: Pedido, entrega: PedidoEntrega}
     */
    private function pedidoConEntrega(Cliente $cliente, User $usuario, string $juego): array
    {
        $pedido = Pedido::create([
            'cliente_id' => $cliente->id,
            'canal_venta' => 'manual',
            'moneda' => 'COP',
            'subtotal' => 50000,
            'total' => 50000,
            'estado_pago' => 'pagado',
            'estado_financiero' => 'pagado',
            'estado_entrega' => 'entregado',
            'estado' => 'completado',
            'creado_por' => $usuario->id,
        ]);
        $pedido->update(['codigo' => 'PED-FICHA-'.$pedido->id]);
        $detalle = $pedido->detalles()->create([
            'juego' => $juego,
            'tipo_cuenta' => 'Primaria',
            'consola' => 'PS5',
            'cantidad' => 1,
            'precio_unitario' => 50000,
            'subtotal' => 50000,
        ]);
        $entrega = PedidoEntrega::create([
            'pedido_detalle_id' => $detalle->id,
            'correo_juego_id' => $this->crearCorreoJuego($juego)->id,
            'estado' => 'asignada',
            'asignado_por' => $usuario->id,
            'asignado_at' => now(),
        ]);

        return ['pedido' => $pedido, 'entrega' => $entrega];
    }

    private function crearCorreoJuego(string $juego): CorreoJuego
    {
        $globalId = DB::table('correo_globales')->insertGetId([
            'correo' => Str::slug($juego).'@example.com',
            'disponible' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return CorreoJuego::create([
            'id_correo_globales' => $globalId,
            'juego' => $juego,
            'correo' => Str::slug($juego).'-cuenta@example.com',
            'contrasena' => 'secreta',
            'fecha_nacimiento' => '2001-01-01',
            'primaria_ps4' => 2,
            'primaria_ps5' => 1,
            'secundaria' => 2,
            'disponible' => 0,
        ]);
    }

    private function juegosComprados(Cliente $cliente): Collection
    {
        $metodo = new ReflectionMethod(ClientePedidoController::class, 'juegosComprados');
        $metodo->setAccessible(true);

        return $metodo->invoke(new ClientePedidoController, $cliente);
    }

    private function juego(Collection $juegos, string $nombre): array
    {
        $juego = $juegos->firstWhere('juego', $nombre);
        $this->assertNotNull($juego, "No se encontró el juego {$nombre}");

        return $juego;
    }
}
