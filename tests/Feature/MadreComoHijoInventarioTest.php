<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\CodigoVerificacion;
use App\Models\CorreoGlobales;
use App\Models\CorreoJuego;
use App\Models\CorreoMadre;
use App\Models\Pedido;
use App\Models\User;
use App\Services\JumpsellerAgotadoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MadreComoHijoInventarioTest extends TestCase
{
    use RefreshDatabase;

    public function test_venta_manual_usa_el_codigo_de_la_madre_cuando_la_madre_es_hijo(): void
    {
        $usuario = User::factory()->create();
        $usuario->givePermissionTo(Permission::findOrCreate('ventas.crear', 'web'));
        $cliente = Cliente::create(['nombre' => 'Cliente prueba']);
        [$madre, $cuenta] = $this->crearMadreJugable();

        CodigoVerificacion::create([
            'id_correo_madre' => $madre->id,
            'codigo' => 'CODIGO-RESPALDO',
            'disponible' => 1,
            'respaldo' => 1,
        ]);
        $codigoVenta = CodigoVerificacion::create([
            'id_correo_madre' => $madre->id,
            'codigo' => 'CODIGO-MOSTRADO',
            'disponible' => 1,
            'respaldo' => 0,
        ]);

        $jumpseller = Mockery::mock(JumpsellerAgotadoService::class);
        $jumpseller->shouldReceive('sincronizarSiAgotado')->once();
        $this->app->instance(JumpsellerAgotadoService::class, $jumpseller);

        $respuesta = $this->actingAs($usuario)->post(route('ventas.store'), [
            'cliente_id' => $cliente->id,
            'juego' => $cuenta->juego,
            'tipo_cuenta' => 'Primaria',
            'consola' => 'PS4',
            'precio' => 50000,
            'moneda' => 'COP',
            'medio_pago' => 'Transferencia',
        ]);

        $this->followRedirects($respuesta)->assertInertia(fn (Assert $pagina) => $pagina
            ->component('Ventas/Create')
            ->where('cuenta_juego.resultado', '1')
            ->where('cuenta_juego.codigo', 'CODIGO-MOSTRADO')
        );

        $this->assertDatabaseHas('ventas', ['id_correo_juego' => $cuenta->id]);
        $this->assertDatabaseHas('codigo_verificacion', [
            'id' => $codigoVenta->id,
            'disponible' => 0,
        ]);
    }

    public function test_consultar_inventario_incluye_una_madre_usada_como_hijo(): void
    {
        $usuario = User::factory()->create();
        $usuario->givePermissionTo(Permission::findOrCreate('inventario.consultar', 'web'));
        [, $cuenta] = $this->crearMadreJugable();

        $this->actingAs($usuario)
            ->get(route('consultar-inventario', [
                'search' => $cuenta->juego,
                'alcance' => 'todas',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->component('CorreoJuego/Inventario')
                ->where('correos.total', 1)
                ->where('correos.data.0.id', $cuenta->id)
                ->where('correos.data.0.es_cuenta_madre', true)
            );
    }

    public function test_consultar_inventario_respeta_el_check_de_disponible(): void
    {
        $usuario = User::factory()->create();
        $usuario->givePermissionTo(Permission::findOrCreate('inventario.consultar', 'web'));
        [, $cuenta] = $this->crearMadreJugable();
        $cuenta->update([
            'primaria_ps4' => 0,
            'primaria_ps5' => 0,
            'secundaria' => 0,
            'disponible' => 0,
        ]);

        $this->actingAs($usuario)
            ->get(route('consultar-inventario', [
                'search' => $cuenta->juego,
                'alcance' => 'disponibles',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->component('CorreoJuego/Inventario')
                ->where('correos.total', 0)
                ->where('resumen.cuentas', 0)
            );

        $this->actingAs($usuario)
            ->get(route('consultar-inventario', [
                'search' => $cuenta->juego,
                'alcance' => 'todas',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->component('CorreoJuego/Inventario')
                ->where('correos.total', 1)
                ->where('correos.data.0.disponible', false)
                ->where('correos.data.0.cupos_primaria_ps4', 0)
                ->where('correos.data.0.cupos_primaria_ps5', 0)
                ->where('correos.data.0.cupo_secundaria', 0)
                ->where('resumen.cupos_primaria_ps4', 0)
                ->where('resumen.cupos_primaria_ps5', 0)
                ->where('resumen.cupos_secundaria', 0)
            );
    }

    public function test_pedido_usa_el_codigo_de_la_madre_cuando_la_madre_es_hijo(): void
    {
        $usuario = User::factory()->create();
        $usuario->givePermissionTo(Permission::findOrCreate('pedidos.entregar', 'web'));
        $cliente = Cliente::create(['nombre' => 'Cliente de pedido']);
        [$madre, $cuenta] = $this->crearMadreJugable();

        CodigoVerificacion::create([
            'id_correo_madre' => $madre->id,
            'codigo' => 'CODIGO-RESPALDO-PEDIDO',
            'disponible' => 1,
            'respaldo' => 1,
        ]);
        $codigoVenta = CodigoVerificacion::create([
            'id_correo_madre' => $madre->id,
            'codigo' => 'CODIGO-PEDIDO',
            'disponible' => 1,
            'respaldo' => 0,
        ]);

        $pedido = Pedido::create([
            'codigo' => 'PED-MADRE-HIJO',
            'cliente_id' => $cliente->id,
            'canal_venta' => 'manual',
            'moneda' => 'COP',
            'subtotal' => 50000,
            'total' => 50000,
            'estado_pago' => 'pagado',
            'estado_financiero' => 'pagado',
            'estado_entrega' => 'pendiente',
            'estado' => 'en_proceso',
            'creado_por' => $usuario->id,
        ]);
        $detalle = $pedido->detalles()->create([
            'juego' => $cuenta->juego,
            'tipo_cuenta' => 'Primaria',
            'consola' => 'PS4',
            'cantidad' => 1,
            'precio_unitario' => 50000,
            'subtotal' => 50000,
        ]);
        $pedido->pagos()->create([
            'metodo_pago' => 'Transferencia',
            'valor_bruto' => 50000,
            'moneda' => 'COP',
            'estado' => 'aprobado',
            'registrado_por' => $usuario->id,
            'aprobado_por' => $usuario->id,
            'aprobado_at' => now(),
        ]);

        $jumpseller = Mockery::mock(JumpsellerAgotadoService::class);
        $jumpseller->shouldReceive('sincronizarAgotados')->once();
        $this->app->instance(JumpsellerAgotadoService::class, $jumpseller);

        $this->actingAs($usuario)
            ->from(route('pedidos.show', $pedido))
            ->post(route('pedidos.generar-entregas', $pedido))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('pedidos.show', $pedido));

        $this->assertDatabaseHas('pedido_entregas', [
            'pedido_detalle_id' => $detalle->id,
            'correo_juego_id' => $cuenta->id,
            'codigo_verificacion_id' => $codigoVenta->id,
        ]);
        $this->assertDatabaseHas('codigo_verificacion', [
            'id' => $codigoVenta->id,
            'disponible' => 0,
        ]);
    }

    private function crearMadreJugable(): array
    {
        $global = CorreoGlobales::create([
            'correo' => 'madre-jugable@example.com',
            'disponible' => 0,
        ]);
        $madre = CorreoMadre::create([
            'correo' => $global->correo,
            'contrasena' => 'clave-segura',
            'id_correo_globales' => $global->id,
            'saldo_usd' => 0,
            'saldo_cop' => 0,
            'fecha_nacimiento' => '2001-01-01 00:00:00',
            'disponible' => 1,
        ]);
        $cuenta = CorreoJuego::create([
            'id_correo_madre' => $madre->id,
            'id_correo_globales' => $global->id,
            'juego' => 'Juego madre de prueba',
            'correo' => $madre->correo,
            'contrasena' => $madre->contrasena,
            'fecha_nacimiento' => $madre->fecha_nacimiento,
            'primaria_ps4' => 0,
            'primaria_ps5' => 2,
            'secundaria' => 1,
            'disponible' => 1,
            'es_cuenta_madre' => 1,
        ]);

        return [$madre, $cuenta];
    }
}
