<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Notificaciones;
use App\Models\PuntosCanje;
use App\Models\PuntosEvidencia;
use App\Models\PuntosMision;
use App\Models\PuntosMovimiento;
use App\Models\PuntosRecompensa;
use App\Services\MrPuntosService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AdminMrPuntosController extends Controller
{
    public function __construct(){ $this->middleware('can:puntos.ver'); }

    public function index()
    {
        return Inertia::render('MrPuntos/Index', [
            'resumen'=>[
                'circulacion'=>(int) PuntosMovimiento::sum('puntos'),
                'ganados'=>(int) PuntosMovimiento::where('puntos','>',0)->sum('puntos'),
                'canjeados'=>(int) abs(PuntosMovimiento::where('tipo','canje')->sum('puntos')),
                'pendientes'=>PuntosEvidencia::where('estado','en_revision')->count(),
            ],
            'misiones'=>PuntosMision::orderBy('orden')->get(),
            'recompensas'=>PuntosRecompensa::orderBy('orden')->get(),
            'evidencias'=>PuntosEvidencia::with(['cliente:id,nombre,telefono,usuario,email','mision:id,titulo,puntos'])->latest()->limit(50)->get()->map(fn($e)=>array_merge($e->toArray(),['archivo_url'=>route('mr-puntos.admin.evidencias.archivo',$e)])),
            'canjes'=>PuntosCanje::with(['cliente:id,nombre,telefono,usuario,email','recompensa:id,nombre,icono'])->latest()->limit(50)->get(),
            'topClientes'=>$this->topClientes(),
        ]);
    }

    private function topClientes()
    {
        $saldos = PuntosMovimiento::query()
            ->select('cliente_id')
            ->selectRaw('SUM(puntos) AS saldo_puntos')
            ->selectRaw('SUM(CASE WHEN puntos > 0 THEN puntos ELSE 0 END) AS puntos_ganados')
            ->selectRaw("SUM(CASE WHEN tipo = 'canje' THEN ABS(puntos) ELSE 0 END) AS puntos_canjeados")
            ->selectRaw('MAX(created_at) AS ultima_actividad')
            ->groupBy('cliente_id');

        return Cliente::query()
            ->joinSub($saldos, 'saldos', fn ($join) => $join->on('saldos.cliente_id', '=', 'clientes.id'))
            ->where('saldos.saldo_puntos', '>', 0)
            ->orderByDesc('saldos.saldo_puntos')
            ->orderBy('clientes.id')
            ->limit(10)
            ->get([
                'clientes.id', 'clientes.nombre', 'clientes.codigo_pais', 'clientes.telefono',
                'clientes.usuario', 'clientes.email', 'saldos.saldo_puntos',
                'saldos.puntos_ganados', 'saldos.puntos_canjeados', 'saldos.ultima_actividad',
            ]);
    }

    public function buscarClientes(Request $request)
    {
        $this->authorize('puntos.ajustar');
        $datos = $request->validate(['q'=>['required','string','min:2','max:100']]);

        return response()->json(
            Cliente::query()
                ->buscar($datos['q'])
                ->select(['clientes.id','clientes.nombre','clientes.codigo_pais','clientes.telefono','clientes.usuario','clientes.email'])
                ->selectSub(
                    PuntosMovimiento::query()->selectRaw('COALESCE(SUM(puntos), 0)')
                        ->whereColumn('puntos_movimientos.cliente_id', 'clientes.id'),
                    'saldo_puntos'
                )
                ->latest('clientes.id')
                ->limit(10)
                ->get()
        );
    }

    public function guardarMision(Request $request, ?PuntosMision $mision=null)
    {
        $this->authorize('puntos.configurar');
        $datos=$request->validate([
            'codigo'=>['required','string','max:80',Rule::unique('puntos_misiones','codigo')->ignore($mision?->id)],'titulo'=>['required','string','max:150'],
            'descripcion'=>['required','string','max:1000'],'instrucciones'=>['nullable','string','max:2000'],'url_accion'=>['nullable','url','max:2000'],'icono'=>['required','string','max:80'],
            'puntos'=>['required','integer','min:1','max:100000'],'frecuencia'=>['required',Rule::in(['una_vez','diaria','por_campana'])],
            'requiere_evidencia'=>['required','boolean'],'activa'=>['required','boolean'],'orden'=>['nullable','integer','min:0'],
        ]);
        PuntosMision::updateOrCreate(['id'=>$mision?->id],$datos);
        return back()->with('success','Misión guardada.');
    }

    public function guardarRecompensa(Request $request, ?PuntosRecompensa $recompensa=null)
    {
        $this->authorize('puntos.configurar');
        $datos=$request->validate(['nombre'=>['required','string','max:150'],'descripcion'=>['required','string','max:1000'],'icono'=>['required','string','max:80'],'costo_puntos'=>['required','integer','min:1'],'stock'=>['nullable','integer','min:0'],'activa'=>['required','boolean'],'orden'=>['nullable','integer','min:0']]);
        PuntosRecompensa::updateOrCreate(['id'=>$recompensa?->id],$datos);
        return back()->with('success','Recompensa guardada.');
    }

    public function aprobar(Request $request,PuntosEvidencia $evidencia,MrPuntosService $puntos){ $this->authorize('puntos.revisar'); $puntos->aprobarEvidencia($evidencia,$request->user()->id); $this->cerrarNotificacionEvidencia($evidencia); return back()->with('success','Evidencia aprobada. Los puntos quedaron disponibles para que el cliente los reclame.'); }
    public function rechazar(Request $request,PuntosEvidencia $evidencia){ $this->authorize('puntos.revisar'); $d=$request->validate(['motivo'=>['required','string','min:5','max:1000']]); if($evidencia->estado!=='en_revision') throw ValidationException::withMessages(['evidencia'=>'Ya fue revisada.']); $evidencia->update(['estado'=>'rechazada','motivo_rechazo'=>$d['motivo'],'revisado_por'=>$request->user()->id,'revisado_at'=>now()]); $this->cerrarNotificacionEvidencia($evidencia); return back()->with('success','Evidencia rechazada.'); }
    public function archivo(PuntosEvidencia $evidencia){ abort_unless(Storage::disk('local')->exists($evidencia->archivo_path),404); return Storage::disk('local')->response($evidencia->archivo_path,null,['Content-Type'=>$evidencia->mime_type,'Cache-Control'=>'private, no-store']); }
    public function entregar(Request $request,PuntosCanje $canje){ $this->authorize('puntos.revisar'); if($canje->estado!=='pendiente') throw ValidationException::withMessages(['canje'=>'El canje ya fue procesado.']); $d=$request->validate(['notas'=>['nullable','string','max:1000']]); $canje->update(['estado'=>'entregado','notas'=>$d['notas']??null,'entregado_por'=>$request->user()->id,'entregado_at'=>now()]); return back()->with('success','Premio marcado como entregado.'); }
    public function cancelar(Request $request,PuntosCanje $canje,MrPuntosService $puntos){ $this->authorize('puntos.revisar'); $d=$request->validate(['notas'=>['required','string','min:5','max:1000']]); $puntos->cancelarCanje($canje,$request->user()->id,$d['notas']); return back()->with('success','Canje cancelado y puntos devueltos.'); }
    public function ajustar(Request $request){ $this->authorize('puntos.ajustar'); $d=$request->validate(['cliente_id'=>['required','exists:clientes,id'],'puntos'=>['required','integer','not_in:0','between:-100000,100000'],'motivo'=>['required','string','min:5','max:500']]); PuntosMovimiento::create(['cliente_id'=>$d['cliente_id'],'puntos'=>$d['puntos'],'tipo'=>'ajuste','descripcion'=>$d['motivo'],'clave_idempotencia'=>'ajuste:'.str()->uuid(),'creado_por'=>$request->user()->id]); return back()->with('success','Saldo ajustado.'); }

    private function cerrarNotificacionEvidencia(PuntosEvidencia $evidencia): void
    {
        Notificaciones::query()
            ->where('tipo', 'evidencia_mr_puntos')
            ->where('mensaje', 'like', "Nueva evidencia de MR Puntos #{$evidencia->id} %")
            ->delete();
    }
}
