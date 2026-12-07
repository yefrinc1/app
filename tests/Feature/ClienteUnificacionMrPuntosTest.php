<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\PuntosCanje;
use App\Models\PuntosEvidencia;
use App\Models\PuntosMision;
use App\Models\PuntosMovimiento;
use App\Models\PuntosProgreso;
use App\Models\PuntosRecompensa;
use App\Models\User;
use App\Services\ClienteUnificacionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClienteUnificacionMrPuntosTest extends TestCase
{
    use RefreshDatabase;

    public function test_unifica_todas_las_relaciones_de_puntos_y_evitar_duplicar_la_mision_diaria(): void
    {
        $operador = User::factory()->create();
        $principal = Cliente::create(['nombre' => 'Cliente principal', 'telefono' => '3001112233']);
        $duplicado = Cliente::create(['nombre' => 'Cliente duplicado', 'email' => 'duplicado@example.com']);
        $mision = PuntosMision::create([
            'codigo' => 'visita_diaria',
            'titulo' => 'Visita diaria',
            'descripcion' => 'Prueba',
            'puntos' => 5,
            'frecuencia' => 'diaria',
        ]);
        $recompensa = PuntosRecompensa::create([
            'nombre' => 'Premio de prueba',
            'descripcion' => 'Prueba',
            'costo_puntos' => 10,
        ]);

        $canje = PuntosCanje::create([
            'cliente_id' => $duplicado->id,
            'recompensa_id' => $recompensa->id,
            'puntos' => 10,
            'estado' => 'pendiente',
        ]);
        PuntosMovimiento::create([
            'cliente_id' => $principal->id,
            'mision_id' => $mision->id,
            'puntos' => 5,
            'tipo' => 'ganado',
            'descripcion' => 'Movimiento principal',
            'clave_idempotencia' => 'movimiento-principal',
        ]);
        $movimientoDuplicado = PuntosMovimiento::create([
            'cliente_id' => $duplicado->id,
            'canje_id' => $canje->id,
            'puntos' => -10,
            'tipo' => 'canje',
            'descripcion' => 'Movimiento duplicado',
            'clave_idempotencia' => 'movimiento-duplicado',
        ]);
        $evidencia = PuntosEvidencia::create([
            'cliente_id' => $duplicado->id,
            'mision_id' => $mision->id,
            'clave_periodo' => now('America/Bogota')->toDateString(),
            'archivo_path' => 'mr-puntos/prueba.jpg',
            'mime_type' => 'image/jpeg',
            'tamano_bytes' => 100,
            'estado' => 'en_revision',
        ]);

        $fecha = now('America/Bogota')->toDateString();
        PuntosProgreso::create([
            'cliente_id' => $principal->id,
            'mision_id' => $mision->id,
            'clave_periodo' => "visita:{$principal->id}:{$fecha}",
            'estado' => 'disponible',
            'origen' => 'mision',
            'completado_at' => now(),
        ]);
        $progresoReclamado = PuntosProgreso::create([
            'cliente_id' => $duplicado->id,
            'mision_id' => $mision->id,
            'clave_periodo' => "visita:{$duplicado->id}:{$fecha}",
            'estado' => 'reclamado',
            'origen' => 'mision',
            'completado_at' => now(),
            'reclamado_at' => now(),
        ]);
        $progresoCompra = PuntosProgreso::create([
            'cliente_id' => $duplicado->id,
            'mision_id' => $mision->id,
            'clave_periodo' => 'compra:100:200:1',
            'estado' => 'disponible',
            'origen' => 'aprobacion',
            'completado_at' => now(),
        ]);

        $servicio = app(ClienteUnificacionService::class);
        $previa = $servicio->vistaPrevia($principal->id, $duplicado->id);
        $resultado = $servicio->unificar([
            'principal_id' => $principal->id,
            'duplicado_id' => $duplicado->id,
            'firma' => $previa['firma'],
            'selecciones' => [
                'nombre' => 'principal',
                'telefono' => 'principal',
                'usuario' => 'principal',
                'email' => 'duplicado',
            ],
            'motivo' => 'Registros duplicados creados por Jumpseller.',
        ], $operador->id);

        $this->assertSame($principal->id, $resultado);
        $this->assertSoftDeleted('clientes', ['id' => $duplicado->id]);
        $this->assertSame($principal->id, $canje->fresh()->cliente_id);
        $this->assertSame($principal->id, $movimientoDuplicado->fresh()->cliente_id);
        $this->assertSame($principal->id, $evidencia->fresh()->cliente_id);
        $this->assertSame($principal->id, $progresoCompra->fresh()->cliente_id);
        $this->assertDatabaseMissing('puntos_progresos', ['cliente_id' => $duplicado->id]);
        $this->assertDatabaseHas('puntos_progresos', [
            'id' => $progresoReclamado->id,
            'cliente_id' => $principal->id,
            'clave_periodo' => "visita:{$principal->id}:{$fecha}",
            'estado' => 'reclamado',
        ]);
        $this->assertSame(1, DB::table('puntos_progresos')
            ->where('clave_periodo', "visita:{$principal->id}:{$fecha}")
            ->count());
        $this->assertSame(-5, (int) PuntosMovimiento::where('cliente_id', $principal->id)->sum('puntos'));
        $this->assertDatabaseHas('cliente_unificaciones', [
            'principal_id_original' => $principal->id,
            'duplicado_id_original' => $duplicado->id,
        ]);
    }
}
