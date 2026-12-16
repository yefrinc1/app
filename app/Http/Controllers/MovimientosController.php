<?php

namespace App\Http\Controllers;

use App\Models\CorreoMadre;
use App\Models\Movimientos;
use App\Models\Ventas;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class MovimientosController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:finanzas.movimientos', ['only' => ['index', 'store', 'update', 'destroy', 'buscarMadres']]);
    }

    public function index(Request $request)
    {
        $filtros = array_merge(['periodo' => '30', 'tipo' => '', 'buscar' => '', 'incluir_ventas' => false], $request->validate([
            'periodo' => ['nullable', 'in:7,30,90,180,365,todo,personalizado'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date'],
            'tipo' => ['nullable', 'in:Ingreso,Egreso,Retiro Utilidades'],
            'buscar' => ['nullable', 'string', 'max:150'],
            'incluir_ventas' => ['nullable', 'boolean'],
        ]));
        [$desde, $hasta] = $this->periodo($filtros);
        $filtros['buscar'] = trim((string) $filtros['buscar']);
        $filtros['incluir_ventas'] = (bool) $filtros['incluir_ventas'];

        $base = Movimientos::query()
            ->when($desde, fn ($query) => $query->where('created_at', '>=', $desde->startOfDay()))
            ->when($hasta, fn ($query) => $query->where('created_at', '<=', $hasta->endOfDay()))
            ->when($filtros['tipo'] !== '', fn ($query) => $query->where('tipo', $filtros['tipo']))
            ->when($filtros['buscar'] !== '', fn ($query) => $query->where(function ($subquery) use ($filtros) {
                $subquery->where('descripcion', 'like', "%{$filtros['buscar']}%")
                    ->orWhere('observaciones', 'like', "%{$filtros['buscar']}%");
            }));

        $ventasBase = Ventas::query()
            ->where('estado', 'activa')
            ->when($desde, fn ($query) => $query->where('created_at', '>=', $desde->startOfDay()))
            ->when($hasta, fn ($query) => $query->where('created_at', '<=', $hasta->endOfDay()));
        $ventasIncluidas = $filtros['incluir_ventas'] ? (int) (clone $ventasBase)->sum('precio') : 0;
        $cantidadVentas = $filtros['incluir_ventas'] ? (clone $ventasBase)->count() : 0;

        $datos = (clone $base)->get();
        $resumen = $this->resumen($datos, $ventasIncluidas, $cantidadVentas);
        $movimientos = (clone $base)->latest()->paginate(15)->appends($request->query());
        $dias = $desde && $hasta ? $desde->diffInDays($hasta) + 1 : null;
        $agruparPorMes = $dias === null || $dias > 90;
        $expresionPeriodo = $agruparPorMes ? "DATE_FORMAT(created_at, '%Y-%m')" : 'DATE(created_at)';

        $evolucionMovimientos = (clone $base)->reorder()
            ->selectRaw("{$expresionPeriodo} periodo,
                SUM(CASE WHEN tipo = 'Ingreso' THEN valor ELSE 0 END) ingresos,
                SUM(CASE WHEN tipo = 'Egreso' THEN valor ELSE 0 END) egresos,
                SUM(CASE WHEN tipo = 'Retiro Utilidades' THEN valor ELSE 0 END) retiros")
            ->groupByRaw($expresionPeriodo)->orderBy('periodo')->get();
        $evolucionVentas = $filtros['incluir_ventas']
            ? (clone $ventasBase)->reorder()
                ->selectRaw("{$expresionPeriodo} periodo, SUM(precio) total")
                ->groupByRaw($expresionPeriodo)->orderBy('periodo')->get()->keyBy('periodo')
            : collect();
        $evolucion = $evolucionMovimientos->keyBy('periodo')
            ->keys()->merge($evolucionVentas->keys())->unique()->sort()->values()
            ->map(function ($periodo) use ($evolucionMovimientos, $evolucionVentas) {
                $movimiento = $evolucionMovimientos->firstWhere('periodo', $periodo);
                $ventas = (int) ($evolucionVentas->get($periodo)?->total ?? 0);

                return [
                    'periodo' => $periodo,
                    'ingresos' => (int) ($movimiento?->ingresos ?? 0) + $ventas,
                    'ingresos_manuales' => (int) ($movimiento?->ingresos ?? 0),
                    'ventas' => $ventas,
                    'egresos' => (int) ($movimiento?->egresos ?? 0),
                    'retiros' => (int) ($movimiento?->retiros ?? 0),
                ];
            });

        $conceptos = (clone $base)->reorder()->whereIn('tipo', ['Egreso', 'Retiro Utilidades'])
            ->select('descripcion')->selectRaw('SUM(valor) total')
            ->groupBy('descripcion')->orderByDesc('total')->limit(10)->get();

        $descripciones = Movimientos::query()
            ->select(['tipo', 'descripcion'])
            ->selectRaw('COUNT(*) usos')
            ->whereNotNull('descripcion')
            ->where('descripcion', '<>', '')
            ->where('descripcion', 'not like', 'Compra saldo %')
            ->groupBy('tipo', 'descripcion')
            ->orderByDesc('usos')
            ->orderBy('descripcion')
            ->get()
            ->groupBy('tipo')
            ->map(fn ($opciones) => $opciones->pluck('descripcion')->values());

        $comparacion = ['disponible' => false, 'ingresos' => null, 'egresos' => null, 'balance' => null];
        if ($desde && $hasta && ($filtros['periodo'] ?? '') !== 'personalizado') {
            $anteriorHasta = $desde->subDay();
            $anteriorDesde = $anteriorHasta->subDays($dias - 1);
            $anterior = Movimientos::query()
                ->whereBetween('created_at', [$anteriorDesde->startOfDay(), $anteriorHasta->endOfDay()])
                ->when($filtros['tipo'] !== '', fn ($query) => $query->where('tipo', $filtros['tipo']))
                ->when($filtros['buscar'] !== '', fn ($query) => $query->where(function ($subquery) use ($filtros) {
                    $subquery->where('descripcion', 'like', "%{$filtros['buscar']}%")
                        ->orWhere('observaciones', 'like', "%{$filtros['buscar']}%");
                }))->get();
            $ventasAnteriores = $filtros['incluir_ventas']
                ? (int) Ventas::query()->where('estado', 'activa')
                    ->whereBetween('created_at', [$anteriorDesde->startOfDay(), $anteriorHasta->endOfDay()])
                    ->sum('precio')
                : 0;
            $cantidadVentasAnteriores = $filtros['incluir_ventas']
                ? Ventas::query()->where('estado', 'activa')
                    ->whereBetween('created_at', [$anteriorDesde->startOfDay(), $anteriorHasta->endOfDay()])
                    ->count()
                : 0;
            $resumenAnterior = $this->resumen($anterior, $ventasAnteriores, $cantidadVentasAnteriores);
            $comparacion = [
                'disponible' => true,
                'ingresos' => $this->variacion($resumen['ingresos'], $resumenAnterior['ingresos']),
                'egresos' => $this->variacion($resumen['egresos'], $resumenAnterior['egresos']),
                'balance' => $this->variacion($resumen['balance_operativo'], $resumenAnterior['balance_operativo']),
            ];
        }

        return Inertia::render('Movimientos/Index', [
            'movimientos' => $movimientos,
            'filtros' => $filtros,
            'resumen' => $resumen,
            'comparacion' => $comparacion,
            'graficos' => [
                'evolucion' => $evolucion,
                'tipos' => [
                    'ingresos' => $resumen['ingresos'],
                    'egresos' => $resumen['egresos'],
                    'retiros' => $resumen['retiros'],
                ],
                'conceptos' => $conceptos,
            ],
            'periodo' => [
                'desde' => $desde?->toDateString(),
                'hasta' => $hasta?->toDateString(),
                'dias' => $dias,
            ],
            'descripciones' => $descripciones,
        ]);
    }

    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'tipo' => ['required', 'in:Ingreso,Egreso,Retiro Utilidades'],
            'descripcion' => ['required', 'string', 'max:150'],
            'valor' => ['required', 'integer', 'min:1'],
            'observaciones' => ['nullable', 'string', 'max:500'],
            'cargar_saldo_madres' => ['nullable', 'boolean'],
            'cargas_madres' => ['nullable', 'array', 'max:20'],
            'cargas_madres.*.madre_id' => [Rule::requiredIf($request->boolean('cargar_saldo_madres')), 'integer', 'distinct', 'exists:correo_madre,id'],
            'cargas_madres.*.saldo_moneda' => [Rule::requiredIf($request->boolean('cargar_saldo_madres')), 'numeric', 'gt:0'],
            'cargas_madres.*.saldo_cop' => [Rule::requiredIf($request->boolean('cargar_saldo_madres')), 'integer', 'min:1'],
        ]);

        if (! ($validatedData['cargar_saldo_madres'] ?? false)) {
            Movimientos::create([
                'tipo' => $validatedData['tipo'],
                'descripcion' => $validatedData['descripcion'],
                'valor' => $validatedData['valor'],
                'observaciones' => $validatedData['observaciones'] ?? null,
            ]);

            return redirect()->back();
        }

        if ($validatedData['tipo'] !== 'Egreso' || $validatedData['descripcion'] !== 'Compra') {
            throw ValidationException::withMessages([
                'cargas_madres' => 'La carga de saldo solo está disponible para movimientos de tipo Egreso con descripción Compra.',
            ]);
        }

        $cargas = collect($validatedData['cargas_madres'] ?? []);
        if ($cargas->isEmpty()) {
            throw ValidationException::withMessages(['cargas_madres' => 'Agrega al menos una madre.']);
        }

        DB::transaction(function () use ($cargas, $validatedData) {
            $madres = CorreoMadre::query()
                ->whereIn('id', $cargas->pluck('madre_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($madres->count() !== $cargas->count()) {
                throw ValidationException::withMessages(['cargas_madres' => 'Una de las madres seleccionadas ya no existe.']);
            }

            $totalesMoneda = [];
            $totalCop = 0;
            $detalle = [];

            foreach ($cargas as $carga) {
                $madre = $madres->get((int) $carga['madre_id']);
                $saldoMoneda = round((float) $carga['saldo_moneda'], 2);
                $saldoCop = (int) $carga['saldo_cop'];
                $moneda = $madre->moneda_saldo ?: 'USD';

                $madre->update([
                    'saldo_usd' => round((float) $madre->saldo_usd + $saldoMoneda, 2),
                    'saldo_cop' => (int) $madre->saldo_cop + $saldoCop,
                ]);

                $totalesMoneda[$moneda] = ($totalesMoneda[$moneda] ?? 0) + $saldoMoneda;
                $totalCop += $saldoCop;
                $detalle[] = "#{$madre->id} +{$this->numeroUsd($saldoMoneda)} {$moneda} / +$".number_format($saldoCop, 0, ',', '.');
            }

            $cantidad = $cargas->count();
            $resumenMonedas = collect($totalesMoneda)
                ->map(fn ($total, $moneda) => $this->numeroUsd($total).' '.$moneda)
                ->implode(' + ');
            $resumenCarga = $cantidad === 1
                ? "Compra saldo madre #{$cargas->first()['madre_id']} · {$resumenMonedas} · $".number_format($totalCop, 0, ',', '.')
                : "Compra saldo {$cantidad} madres · {$resumenMonedas} · $".number_format($totalCop, 0, ',', '.');
            $observaciones = $resumenCarga.' · '.implode('; ', $detalle);
            if (! empty($validatedData['observaciones'])) {
                $observaciones .= ' · '.$validatedData['observaciones'];
            }

            Movimientos::create([
                'tipo' => 'Egreso',
                'descripcion' => 'Compra',
                'valor' => $totalCop,
                'observaciones' => Str::limit($observaciones, 250, '…'),
            ]);
        });

        return redirect()->back();
    }

    public function buscarMadres(Request $request)
    {
        $datos = $request->validate(['q' => ['nullable', 'string', 'min:2', 'max:120']]);

        return response()->json(
            CorreoMadre::query()
                ->withCount(['correosJuegos as hijos_sin_juego' => fn ($query) => $query->hijosReales()->where(fn ($hijos) => $hijos->whereNull('juego')->orWhere('juego', ''))])
                ->whereHas('correosJuegos', fn ($query) => $query->hijosReales()->where(fn ($hijos) => $hijos->whereNull('juego')->orWhere('juego', '')))
                ->when($datos['q'] ?? null, fn ($query, $termino) => $query->where('correo', 'like', '%'.$termino.'%'))
                ->orderBy('correo')
                ->limit(30)
                ->get(['id', 'correo', 'saldo_usd', 'moneda_saldo', 'saldo_cop'])
        );
    }

    public function update(Request $request, string $id)
    {
        $movimiento = Movimientos::findOrFail($id);
        $this->asegurarMovimientoEditable($movimiento);

        $validatedData = $request->validate([
            'tipo' => ['required', 'in:Ingreso,Egreso,Retiro Utilidades'],
            'descripcion' => ['required', 'string', 'max:150'],
            'valor' => ['required', 'integer', 'min:1'],
            'observaciones' => ['nullable', 'string', 'max:500'],
        ]);

        $movimiento->update([
            'tipo' => $validatedData['tipo'],
            'descripcion' => $validatedData['descripcion'],
            'valor' => $validatedData['valor'],
            'observaciones' => $validatedData['observaciones'] ?? null,
        ]);

        return redirect()->back();
    }

    public function destroy(string $id)
    {
        $movimiento = Movimientos::findOrFail($id);
        $this->asegurarMovimientoEditable($movimiento);
        $movimiento->delete();

        return redirect()->back();
    }

    private function periodo(array $filtros): array
    {
        if (($filtros['periodo'] ?? '30') === 'todo') {
            return [null, null];
        }
        if (($filtros['periodo'] ?? '') === 'personalizado' && ! empty($filtros['desde']) && ! empty($filtros['hasta'])) {
            $desde = CarbonImmutable::parse($filtros['desde']);
            $hasta = CarbonImmutable::parse($filtros['hasta']);

            return $desde->lte($hasta) ? [$desde, $hasta] : [$hasta, $desde];
        }

        $dias = in_array((int) ($filtros['periodo'] ?? 30), [7, 30, 90, 180, 365], true) ? (int) $filtros['periodo'] : 30;
        $hasta = CarbonImmutable::today();

        return [$hasta->subDays($dias - 1), $hasta];
    }

    private function resumen($movimientos, int $ventas = 0, int $cantidadVentas = 0): array
    {
        $ingresosManuales = (int) $movimientos->where('tipo', 'Ingreso')->sum('valor');
        $ingresos = $ingresosManuales + $ventas;
        $egresos = (int) $movimientos->where('tipo', 'Egreso')->sum('valor');
        $retiros = (int) $movimientos->where('tipo', 'Retiro Utilidades')->sum('valor');

        return [
            'movimientos' => $movimientos->count(),
            'ingresos' => $ingresos,
            'ingresos_manuales' => $ingresosManuales,
            'ventas' => $ventas,
            'cantidad_ventas' => $cantidadVentas,
            'egresos' => $egresos,
            'retiros' => $retiros,
            'balance_operativo' => $ingresos - $egresos,
            'saldo_neto' => $ingresos - $egresos - $retiros,
        ];
    }

    private function variacion(int $actual, int $anterior): float
    {
        if ($anterior === 0) {
            return $actual === 0 ? 0 : 100;
        }

        return round((($actual - $anterior) / abs($anterior)) * 100, 1);
    }

    private function numeroUsd(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 2, '.', ''), '0'), '.');
    }

    private function asegurarMovimientoEditable(Movimientos $movimiento): void
    {
        if ($movimiento->tipo === 'Egreso'
            && ($movimiento->descripcion === 'Compra' && Str::startsWith((string) $movimiento->observaciones, 'Compra saldo ')
                || Str::startsWith($movimiento->descripcion, 'Compra saldo '))) {
            throw ValidationException::withMessages([
                'movimiento' => 'Este movimiento actualizó saldos de madres y no se puede editar ni eliminar para evitar descuadres.',
            ]);
        }
    }
}
