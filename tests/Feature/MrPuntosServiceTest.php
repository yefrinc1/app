<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\InstalacionEvidencia;
use App\Models\Notificaciones;
use App\Models\Pedido;
use App\Models\PedidoPago;
use App\Models\PuntosCanje;
use App\Models\PuntosEvidencia;
use App\Models\PuntosMision;
use App\Models\PuntosMovimiento;
use App\Models\PuntosProgreso;
use App\Models\PuntosRecompensa;
use App\Models\User;
use App\Services\MrPuntosService;
use App\Services\PedidoTotalesService;
use Database\Seeders\MrPuntosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Inertia\Testing\AssertableInertia as Assert;

class MrPuntosServiceTest extends TestCase
{
    use RefreshDatabase;

    private MrPuntosService $puntos;
    private Cliente $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MrPuntosSeeder::class);
        $this->puntos = app(MrPuntosService::class);
        $this->cliente = Cliente::create(['nombre'=>'Cliente MR Puntos']);
    }

    public function test_la_visita_y_la_oferta_se_completan_una_vez_y_se_deben_reclamar(): void
    {
        $this->assertTrue($this->puntos->registrarVisita($this->cliente));
        $this->assertFalse($this->puntos->registrarVisita($this->cliente));
        $this->assertTrue($this->puntos->registrarOferta($this->cliente));
        $this->assertFalse($this->puntos->registrarOferta($this->cliente));

        $this->assertSame(0, $this->puntos->saldo($this->cliente->id));
        $this->assertSame(0, PuntosMovimiento::count());

        $visita = PuntosMision::where('codigo', 'visita_diaria')->firstOrFail();
        $oferta = PuntosMision::where('codigo', 'ver_oferta')->firstOrFail();
        $this->assertSame(5, $this->puntos->reclamar($this->cliente, $visita)['saldo']);
        $this->assertSame(10, $this->puntos->reclamar($this->cliente, $oferta)['saldo']);
        $this->assertSame(10, $this->puntos->saldo($this->cliente->id));
        $this->assertSame(2, PuntosMovimiento::count());
    }

    public function test_una_evidencia_de_instalacion_aprobada_deja_diez_puntos_para_reclamar_una_sola_vez(): void
    {
        $this->assertTrue($this->puntos->completarParaReclamar(
            $this->cliente->id,
            'evidencia_instalacion_aprobada',
            'evidencia-instalacion:99',
            ['motivo'=>'Evidencia de instalación aprobada'],
            'aprobacion'
        ));
        $this->assertFalse($this->puntos->completarParaReclamar(
            $this->cliente->id,
            'evidencia_instalacion_aprobada',
            'evidencia-instalacion:99',
            ['motivo'=>'Evidencia de instalación aprobada'],
            'aprobacion'
        ));
        $this->assertSame(0, $this->puntos->saldo($this->cliente->id));
        $this->assertSame(10, $this->puntos->reclamarProgreso($this->cliente, PuntosProgreso::firstOrFail())['saldo']);
    }

    public function test_aprobar_la_evidencia_de_instalacion_desde_garantias_acredita_los_puntos(): void
    {
        $admin = User::factory()->create();
        Permission::firstOrCreate(['name'=>'garantias.revisar','guard_name'=>'web']);
        $admin->givePermissionTo('garantias.revisar');
        $evidencia = InstalacionEvidencia::create([
            'cliente_id'=>$this->cliente->id,
            'tipo_archivo'=>'imagen',
            'archivo_path'=>'evidencias/prueba.jpg',
            'nombre_original'=>'prueba.jpg',
            'mime_type'=>'image/jpeg',
            'tamano_bytes'=>100,
            'estado'=>'en_revision',
            'declaracion_aceptada'=>true,
            'enviado_at'=>now(),
        ]);

        $this->actingAs($admin)
            ->patch(route('garantias.evidencias.aprobar', $evidencia))
            ->assertRedirect();

        $this->assertSame('aprobada', $evidencia->fresh()->estado);
        $this->assertSame(0, $this->puntos->saldo($this->cliente->id));
        $progreso = PuntosProgreso::where('clave_periodo','evidencia-instalacion:'.$evidencia->id)->firstOrFail();
        $this->assertSame('aprobacion', $progreso->origen);
        $this->assertSame(10, $this->puntos->reclamarProgreso($this->cliente, $progreso)['saldo']);
    }

    public function test_aprobar_evidencia_entrega_los_puntos_una_sola_vez(): void
    {
        $admin = User::factory()->create();
        $mision = PuntosMision::where('codigo','comentario_instagram')->firstOrFail();
        $evidencia = PuntosEvidencia::create([
            'cliente_id'=>$this->cliente->id,'mision_id'=>$mision->id,'archivo_path'=>'prueba.jpg',
            'mime_type'=>'image/jpeg','tamano_bytes'=>100,'estado'=>'en_revision',
        ]);
        $this->puntos->aprobarEvidencia($evidencia,$admin->id);
        $this->assertSame(0,$this->puntos->saldo($this->cliente->id));
        $this->assertSame(20,$this->puntos->reclamarProgreso($this->cliente, PuntosProgreso::firstOrFail())['saldo']);
        $this->expectException(ValidationException::class);
        $this->puntos->aprobarEvidencia($evidencia,$admin->id);
    }

    public function test_el_comentario_de_instagram_diario_acepta_una_evidencia_por_dia(): void
    {
        Storage::fake('local');
        $usuario = User::factory()->create(['email_verified_at'=>now()]);
        Role::firstOrCreate(['name'=>'cliente','guard_name'=>'web']);
        $usuario->assignRole('cliente');
        $this->cliente->update(['user_id'=>$usuario->id]);
        $mision = PuntosMision::where('codigo','comentario_instagram_diario')->firstOrFail();

        $this->actingAs($usuario)->post(route('portal.puntos.evidencia', $mision), [
            'archivo'=>UploadedFile::fake()->image('comentario-hoy.jpg'),
            'comentario'=>'Mi comentario positivo de hoy',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Notificaciones::where('tipo', 'evidencia_mr_puntos')->count());
        $this->assertStringContainsString(
            'Cliente MR Puntos',
            Notificaciones::where('tipo', 'evidencia_mr_puntos')->value('mensaje')
        );

        $this->post(route('portal.puntos.evidencia', $mision), [
            'archivo'=>UploadedFile::fake()->image('comentario-repetido.jpg'),
        ])->assertSessionHasErrors('evidencia');

        $this->assertSame(1, Notificaciones::where('tipo', 'evidencia_mr_puntos')->count());

        $this->travel(1)->days();
        $this->post(route('portal.puntos.evidencia', $mision), [
            'archivo'=>UploadedFile::fake()->image('comentario-manana.jpg'),
            'comentario'=>'Un nuevo comentario positivo',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, Notificaciones::where('tipo', 'evidencia_mr_puntos')->count());

        $evidencias = PuntosEvidencia::where('mision_id',$mision->id)->oldest()->get();
        $this->assertCount(2, $evidencias);
        $this->assertNotSame($evidencias[0]->clave_periodo, $evidencias[1]->clave_periodo);

        $admin = User::factory()->create();
        $this->puntos->aprobarEvidencia($evidencias[0], $admin->id);
        $this->puntos->aprobarEvidencia($evidencias[1], $admin->id);
        $this->assertSame(0, $this->puntos->saldo($this->cliente->id));
        foreach (PuntosProgreso::where('origen','aprobacion')->get() as $progreso) {
            $this->puntos->reclamarProgreso($this->cliente, $progreso);
        }
        $this->assertSame(10, $this->puntos->saldo($this->cliente->id));
    }

    public function test_un_pedido_pagado_deja_diez_puntos_por_cada_juego_para_reclamar(): void
    {
        $admin = User::factory()->create();
        $pedido = Pedido::create([
            'codigo'=>'PED-PUNTOS-1','cliente_id'=>$this->cliente->id,'canal_venta'=>'manual','moneda'=>'COP',
            'subtotal'=>200000,'descuento'=>0,'total'=>200000,'estado'=>'pendiente','creado_por'=>$admin->id,
        ]);
        $pedido->detalles()->create([
            'juego'=>'Juego de prueba','tipo_cuenta'=>'Primaria','consola'=>'PS5','cantidad'=>2,
            'precio_unitario'=>100000,'descuento'=>0,'subtotal'=>200000,
        ]);
        PedidoPago::create([
            'pedido_id'=>$pedido->id,'metodo_pago'=>'Efectivo','valor_bruto'=>200000,'moneda'=>'COP',
            'estado'=>'aprobado','registrado_por'=>$admin->id,'aprobado_por'=>$admin->id,'aprobado_at'=>now(),
        ]);

        app(PedidoTotalesService::class)->recalcular($pedido);
        app(PedidoTotalesService::class)->recalcular($pedido->fresh());

        $pendientes = PuntosProgreso::where('cliente_id',$this->cliente->id)->where('origen','aprobacion')->get();
        $this->assertCount(2, $pendientes);
        $this->assertSame(0, $this->puntos->saldo($this->cliente->id));
        foreach ($pendientes as $progreso) $this->puntos->reclamarProgreso($this->cliente, $progreso);
        $this->assertSame(20, $this->puntos->saldo($this->cliente->id));
    }

    public function test_canje_descuenta_stock_y_al_cancelarlo_devuelve_puntos(): void
    {
        $admin=User::factory()->create();
        PuntosMovimiento::create(['cliente_id'=>$this->cliente->id,'puntos'=>200,'tipo'=>'ajuste','descripcion'=>'Carga inicial','clave_idempotencia'=>'carga-test']);
        $premio=PuntosRecompensa::create(['nombre'=>'Premio limitado','descripcion'=>'Prueba','costo_puntos'=>100,'stock'=>1,'activa'=>true]);
        $canje=$this->puntos->canjear($this->cliente,$premio);
        $this->assertSame(100,$this->puntos->saldo($this->cliente->id));
        $this->assertSame(0,$premio->fresh()->stock);
        $this->puntos->cancelarCanje($canje,$admin->id,'No disponible para entrega');
        $this->assertSame(200,$this->puntos->saldo($this->cliente->id));
        $this->assertSame(1,$premio->fresh()->stock);
        $this->assertSame('cancelado',$canje->fresh()->estado);
    }

    public function test_no_permite_canjear_sin_saldo(): void
    {
        $premio=PuntosRecompensa::firstOrFail();
        $this->expectException(ValidationException::class);
        $this->puntos->canjear($this->cliente,$premio);
        $this->assertSame(0,PuntosCanje::count());
    }

    public function test_el_catalogo_inicial_tiene_los_cinco_premios_y_no_muestra_el_sorteo(): void
    {
        $this->assertSame([
            'Descuento de $5.000'=>150,
            'Descuento de $25.000'=>650,
            'Descuento de $50.000'=>1200,
            'Juego en secundaria a elección'=>2000,
            'Juego en primaria a elección'=>4000,
        ], PuntosRecompensa::query()->where('activa', true)->orderBy('orden')->pluck('costo_puntos', 'nombre')->all());

        $this->assertFalse(PuntosRecompensa::query()
            ->where('nombre', 'Participación en sorteo')
            ->where('activa', true)
            ->exists());
        $this->assertTrue(PuntosRecompensa::where('nombre','Descuento de $25.000')->value('descripcion') !== null);
        $this->assertStringContainsString('acumular', PuntosRecompensa::where('nombre','Descuento de $25.000')->value('descripcion'));
    }

    public function test_el_administrador_puede_buscar_un_cliente_para_ajustar_su_saldo(): void
    {
        $admin = User::factory()->create();
        Permission::firstOrCreate(['name'=>'puntos.ver','guard_name'=>'web']);
        Permission::firstOrCreate(['name'=>'puntos.ajustar','guard_name'=>'web']);
        $admin->givePermissionTo(['puntos.ver','puntos.ajustar']);
        $this->cliente->update(['nombre'=>'Cliente Buscable','telefono'=>'3001234567']);
        PuntosMovimiento::create([
            'cliente_id'=>$this->cliente->id,'puntos'=>75,'tipo'=>'ajuste',
            'descripcion'=>'Saldo de prueba','clave_idempotencia'=>'ajuste-busqueda-prueba',
        ]);

        $this->actingAs($admin)
            ->getJson(route('mr-puntos.admin.clientes.buscar', ['q'=>'Buscable']))
            ->assertOk()
            ->assertJsonFragment([
                'id'=>$this->cliente->id,
                'nombre'=>'Cliente Buscable',
                'saldo_puntos'=>'75',
            ]);
    }

    public function test_el_administrador_ve_el_top_diez_ordenado_por_saldo_actual(): void
    {
        $admin = User::factory()->create();
        Permission::firstOrCreate(['name'=>'puntos.ver','guard_name'=>'web']);
        $admin->givePermissionTo('puntos.ver');
        $segundo = Cliente::create(['nombre'=>'Segundo lugar']);
        $primero = Cliente::create(['nombre'=>'Primer lugar']);

        PuntosMovimiento::create([
            'cliente_id'=>$this->cliente->id,'puntos'=>50,'tipo'=>'ganado',
            'descripcion'=>'Saldo tercero','clave_idempotencia'=>'top-tercero',
        ]);
        PuntosMovimiento::create([
            'cliente_id'=>$segundo->id,'puntos'=>100,'tipo'=>'ganado',
            'descripcion'=>'Saldo segundo','clave_idempotencia'=>'top-segundo',
        ]);
        PuntosMovimiento::create([
            'cliente_id'=>$primero->id,'puntos'=>200,'tipo'=>'ganado',
            'descripcion'=>'Saldo primero','clave_idempotencia'=>'top-primero',
        ]);
        PuntosMovimiento::create([
            'cliente_id'=>$primero->id,'puntos'=>-25,'tipo'=>'canje',
            'descripcion'=>'Canje primero','clave_idempotencia'=>'top-canje-primero',
        ]);

        $this->actingAs($admin)->get(route('mr-puntos.admin.index'))
            ->assertOk()
            ->assertInertia(fn(Assert $pagina)=>$pagina
                ->component('MrPuntos/Index')
                ->has('topClientes',3)
                ->where('topClientes.0.id',$primero->id)
                ->where('topClientes.0.saldo_puntos','175')
                ->where('topClientes.0.puntos_ganados','200')
                ->where('topClientes.0.puntos_canjeados','25')
                ->where('topClientes.1.id',$segundo->id));
    }

    public function test_el_cliente_ve_sus_misiones_y_los_endpoints_no_duplican_puntos(): void
    {
        $usuario=User::factory()->create(['email_verified_at'=>now()]);
        Role::firstOrCreate(['name'=>'cliente','guard_name'=>'web']);
        $usuario->assignRole('cliente');
        $this->cliente->update(['user_id'=>$usuario->id]);

        $this->actingAs($usuario)->get(route('portal.puntos.index'))
            ->assertOk()->assertInertia(fn(Assert $pagina)=>$pagina
                ->component('PortalCliente/MrPuntos')->where('saldo',0)->has('misiones',4)
                ->where('misiones.0.lista_para_reclamar', true)
                ->where('auth.mr_puntos_pendientes', 1));

        $this->post(route('portal.puntos.oferta'))->assertOk()->assertJson(['desbloqueada'=>true]);
        $this->post(route('portal.puntos.oferta'))->assertOk()->assertJson(['desbloqueada'=>false]);

        $visita = PuntosMision::where('codigo', 'visita_diaria')->firstOrFail();
        $oferta = PuntosMision::where('codigo', 'ver_oferta')->firstOrFail();
        $this->post(route('portal.puntos.reclamar', $visita))->assertOk()->assertJson(['puntos'=>5,'saldo'=>5]);
        $this->post(route('portal.puntos.reclamar', $oferta))->assertOk()->assertJson(['puntos'=>5,'saldo'=>10]);
        $this->get(route('portal.puntos.saldo'))->assertOk()->assertJson(['saldo'=>10,'pendientes'=>0]);
        $this->post(route('portal.puntos.reclamar', $oferta))->assertSessionHasErrors('mision');
        $this->assertTrue($this->puntos->completarParaReclamar(
            $this->cliente->id,'compra_aprobada','compra-ruta-prueba',
            ['motivo'=>'Compra aprobada: Juego de ruta'],'aprobacion'
        ));
        $progreso = PuntosProgreso::where('clave_periodo','compra-ruta-prueba')->firstOrFail();
        $this->get(route('portal.puntos.index'))->assertOk()->assertInertia(fn(Assert $pagina)=>$pagina
            ->has('reclamosPendientes',1)
            ->where('reclamosPendientes.0.motivo','Compra aprobada: Juego de ruta'));
        $this->post(route('portal.puntos.reclamos.reclamar',$progreso))
            ->assertOk()->assertJson(['puntos'=>10,'saldo'=>20,'motivo'=>'Compra aprobada: Juego de ruta']);
        $this->assertSame(20,$this->puntos->saldo($this->cliente->id));
    }
}
