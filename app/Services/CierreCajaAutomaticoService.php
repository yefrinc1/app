<?php

namespace App\Services;

use App\Models\CierreCaja;
use App\Models\Movimientos;
use App\Models\Ventas;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CierreCajaAutomaticoService
{
    public function ejecutar(Carbon|string|null $fecha = null): array
    {
        $fechaCierre = $fecha
            ? Carbon::parse($fecha, config('app.timezone'))->toDateString()
            : Carbon::yesterday(config('app.timezone'))->toDateString();

        return DB::transaction(function () use ($fechaCierre) {
            $existente = CierreCaja::whereDate('fecha', $fechaCierre)->first();
            if ($existente) {
                return ['cierre' => $existente, 'creado' => false];
            }

            $ultimoCierre = CierreCaja::query()
                ->whereDate('fecha', '<', $fechaCierre)
                ->orderByDesc('fecha')
                ->first();
            $saldoInicial = (int) ($ultimoCierre->saldo_final ?? 0);

            $ventas = (int) Ventas::whereDate('created_at', $fechaCierre)->sum('precio');
            $movimientosIngreso = (int) Movimientos::whereDate('created_at', $fechaCierre)
                ->where('tipo', 'Ingreso')
                ->sum('valor');
            $egresos = (int) Movimientos::whereDate('created_at', $fechaCierre)
                ->where('tipo', 'Egreso')
                ->sum('valor');
            $retiroUtilidades = (int) Movimientos::whereDate('created_at', $fechaCierre)
                ->where('tipo', 'Retiro Utilidades')
                ->sum('valor');
            $ingresos = $ventas + $movimientosIngreso;
            $saldoFinal = $saldoInicial + $ingresos - $egresos - $retiroUtilidades;

            $cierre = CierreCaja::firstOrCreate(
                ['fecha' => $fechaCierre],
                [
                    'saldo_inicial' => $saldoInicial,
                    'ingresos' => $ingresos,
                    'egresos' => $egresos,
                    'saldo_final' => $saldoFinal,
                    'observaciones' => 'Cierre generado automáticamente por el programador de Laravel.',
                ]
            );

            return ['cierre' => $cierre, 'creado' => $cierre->wasRecentlyCreated];
        });
    }
}
