<?php

namespace App\Http\Controllers;

use App\Models\Notificaciones;
use App\Models\PuntosEvidencia;
use App\Models\PuntosMision;
use App\Models\PuntosMovimiento;
use App\Models\PuntosProgreso;
use App\Models\PuntosRecompensa;
use App\Services\MrPuntosService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PortalMrPuntosController extends Controller
{
    public function index(Request $request, MrPuntosService $puntos)
    {
        $cliente = $request->user()->cliente()->firstOrFail();
        $progresos = PuntosProgreso::query()->where('cliente_id',$cliente->id)->where('origen','mision')
            ->latest('completado_at')->get()->unique('mision_id')->keyBy('mision_id');
        $reclamosPendientes = PuntosProgreso::query()
            ->where('cliente_id',$cliente->id)->where('estado','disponible')->where('origen','aprobacion')
            ->with('mision:id,titulo,puntos,icono')->oldest('completado_at')->get()
            ->map(fn ($progreso) => [
                'id'=>$progreso->id,'titulo'=>$progreso->mision->titulo,'puntos'=>$progreso->mision->puntos,
                'icono'=>$progreso->mision->icono,'motivo'=>$progreso->metadata['motivo'] ?? $progreso->mision->titulo,
                'completado_at'=>$progreso->completado_at,
            ])->values();
        $evidencias = PuntosEvidencia::query()->where('cliente_id', $cliente->id)->with('mision:id,titulo,puntos')->latest()->get();

        $misiones = PuntosMision::query()->where('activa', true)
            ->whereNotIn('codigo', ['evidencia_instalacion_aprobada','compra_aprobada'])
            ->where(fn ($q) => $q->whereNull('inicia_at')->orWhere('inicia_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('termina_at')->orWhere('termina_at', '>=', now()))
            ->orderBy('orden')->get()->map(function ($mision) use ($progresos, $evidencias) {
                $ultima = $evidencias->first(function ($evidencia) use ($mision) {
                    if ($evidencia->mision_id !== $mision->id) return false;
                    if ($mision->frecuencia !== 'diaria') return true;
                    return $evidencia->clave_periodo === now('America/Bogota')->toDateString();
                });
                $progreso = $progresos->get($mision->id);
                return [
                    'id'=>$mision->id,'codigo'=>$mision->codigo,'titulo'=>$mision->titulo,'descripcion'=>$mision->descripcion,
                    'instrucciones'=>$mision->instrucciones,'icono'=>$mision->icono,'puntos'=>$mision->puntos,
                    'requiere_evidencia'=>$mision->requiere_evidencia,'frecuencia'=>$mision->frecuencia,'url_accion'=>$mision->url_accion,
                    'lista_para_reclamar'=>$progreso?->estado === 'disponible','reclamada'=>$progreso?->estado === 'reclamado',
                    'evidencia_estado'=>$ultima?->estado,'motivo_rechazo'=>$ultima?->motivo_rechazo,
                ];
            });

        return Inertia::render('PortalCliente/MrPuntos', [
            'saldo'=>$puntos->saldo($cliente->id),
            'reclamosPendientes'=>$reclamosPendientes,
            'misiones'=>$misiones,
            'recompensas'=>PuntosRecompensa::query()->where('activa', true)->orderBy('orden')->get(),
            'movimientos'=>PuntosMovimiento::query()->where('cliente_id',$cliente->id)->with('mision:id,titulo')->latest()->limit(50)->get(),
            'canjes'=>$cliente->puntosCanjes()->with('recompensa:id,nombre,icono')->latest()->get(),
        ]);
    }

    public function verOferta(Request $request, MrPuntosService $puntos)
    {
        $cliente = $request->user()->cliente()->firstOrFail();
        $desbloqueada = $puntos->registrarOferta($cliente);
        return response()->json(['desbloqueada'=>$desbloqueada]);
    }

    public function saldo(Request $request, MrPuntosService $puntos)
    {
        $cliente = $request->user()->cliente()->firstOrFail();

        return response()->json([
            'saldo'=>$puntos->saldo($cliente->id),
            'pendientes'=>PuntosProgreso::query()->where('cliente_id',$cliente->id)
                ->where('estado','disponible')->count(),
        ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function reclamar(Request $request, PuntosMision $mision, MrPuntosService $puntos)
    {
        return response()->json($puntos->reclamar($request->user()->cliente()->firstOrFail(), $mision));
    }

    public function reclamarPendiente(Request $request, PuntosProgreso $progreso, MrPuntosService $puntos)
    {
        return response()->json($puntos->reclamarProgreso($request->user()->cliente()->firstOrFail(), $progreso));
    }

    public function evidencia(Request $request, PuntosMision $mision)
    {
        $cliente = $request->user()->cliente()->firstOrFail();
        abort_unless($mision->activa && $mision->requiere_evidencia, 404);
        $clavePeriodo = $mision->frecuencia === 'diaria'
            ? now('America/Bogota')->toDateString()
            : 'permanente';
        $evidenciaExistente = PuntosEvidencia::query()
            ->where('cliente_id',$cliente->id)
            ->where('mision_id',$mision->id)
            ->whereIn('estado',['en_revision','aprobada'])
            ->where(function ($query) use ($clavePeriodo) {
                $query->where('clave_periodo', $clavePeriodo);
                if ($clavePeriodo === 'permanente') $query->orWhereNull('clave_periodo');
            })
            ->exists();
        if ($evidenciaExistente) {
            $mensaje = $mision->frecuencia === 'diaria'
                ? 'Ya enviaste la evidencia de esta misión hoy. Podrás participar nuevamente mañana.'
                : 'Ya tienes una evidencia en revisión o aprobada para esta misión.';
            throw ValidationException::withMessages(['evidencia'=>$mensaje]);
        }
        $datos = $request->validate(['archivo'=>['required','image','mimes:jpg,jpeg,png,webp','max:5120'],'comentario'=>['nullable','string','max:500']]);
        $archivo = $request->file('archivo');
        $ruta = $archivo->store("mr-puntos/{$cliente->id}", 'local');
        $evidencia = PuntosEvidencia::create([
            'cliente_id'=>$cliente->id,'mision_id'=>$mision->id,'clave_periodo'=>$clavePeriodo,'archivo_path'=>$ruta,
            'mime_type'=>$archivo->getMimeType(),'tamano_bytes'=>$archivo->getSize(),
            'comentario'=>$datos['comentario'] ?? null,'estado'=>'en_revision',
        ]);

        try {
            $nombreCliente = $cliente->nombre ?: $cliente->usuario ?: $cliente->telefono ?: $cliente->email ?: "Cliente #{$cliente->id}";
            Notificaciones::create([
                'tipo'=>'evidencia_mr_puntos',
                'mensaje'=>Str::limit("Nueva evidencia de MR Puntos #{$evidencia->id} de {$nombreCliente} para la misión {$mision->titulo} (+{$mision->puntos} puntos).", 250),
            ]);
        } catch (\Throwable) {
            // La evidencia no debe perderse si el módulo de notificaciones no está disponible.
        }
        return back()->with('success','Evidencia enviada. Recibirás los puntos cuando sea aprobada.');
    }

    public function canjear(Request $request, PuntosRecompensa $recompensa, MrPuntosService $puntos)
    {
        $puntos->canjear($request->user()->cliente()->firstOrFail(), $recompensa);
        return back()->with('success','Premio reclamado. MRJUEGOZ revisará la entrega.');
    }
}
