<?php

namespace App\Services;

use App\Models\Movimientos;
use App\Models\PedidoReembolso;
use App\Models\Presupuesto;
use App\Models\Ventas;
use Carbon\Carbon;

class TelegramResumenService
{
    public function __construct(private TelegramNotifier $telegram)
    {
    }

    public function enviarDia(?Carbon $fecha = null): bool
    {
        return $this->telegram->enviar($this->textoDia($fecha));
    }

    public function enviarMes(?Carbon $fecha = null): bool
    {
        return $this->telegram->enviar($this->textoMes($fecha));
    }

    public function textoDia(?Carbon $fecha = null, bool $cierre = true): string
    {
        $dia = ($fecha ?? now('America/Bogota'))->copy()->timezone('America/Bogota')->startOfDay();
        $presupuesto = $this->presupuesto($dia);
        $diasDelMes = $dia->daysInMonth;
        $real = $this->cifrasEntre($dia->copy()->startOfDay(), $dia->copy()->endOfDay());
        $objetivo = [
            'ventas' => $presupuesto ? (int) round($presupuesto->ventas_objetivo / $diasDelMes) : 0,
            'ingresos' => $presupuesto ? (int) round($presupuesto->ingresos_objetivo / $diasDelMes) : 0,
            'utilidad' => $presupuesto ? (int) round($presupuesto->utilidad_objetivo / $diasDelMes) : 0,
        ];

        return $this->armarMensaje(
            ($cierre ? '📊 Cierre del día ' : '📊 Hoy ').$dia->format('d/m/Y'),
            $real,
            $objetivo
        );
    }

    public function textoMes(?Carbon $fecha = null): string
    {
        $fecha = ($fecha ?? now('America/Bogota'))->copy()->timezone('America/Bogota');
        $inicio = $fecha->copy()->startOfMonth();
        $fin = $fecha->copy()->endOfMonth();
        $presupuesto = $this->presupuesto($fecha);
        $real = $this->cifrasEntre($inicio, $fin);
        $objetivo = [
            'ventas' => (int) ($presupuesto?->ventas_objetivo ?? 0),
            'ingresos' => (int) ($presupuesto?->ingresos_objetivo ?? 0),
            'utilidad' => (int) ($presupuesto?->utilidad_objetivo ?? 0),
        ];

        $meses = [1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'];

        return $this->armarMensaje(
            '📅 Resumen del mes '.$meses[$fecha->month].' '.$fecha->year,
            $real,
            $objetivo
        );
    }

    private function presupuesto(Carbon $fecha): ?Presupuesto
    {
        return Presupuesto::query()
            ->where('anio', $fecha->year)
            ->where('mes', $fecha->month)
            ->first();
    }

    /**
     * @return array{ventas: int, ingresos: int, egresos: int, utilidad: int}
     */
    private function cifrasEntre(Carbon $desde, Carbon $hasta): array
    {
        $ventas = Ventas::query()
            ->whereBetween('created_at', [$desde, $hasta])
            ->where(function ($query) {
                $query->whereNull('estado')->orWhere('estado', 'activa');
            });

        $ingresosVentas = (float) (clone $ventas)->sum('precio');
        $otrosIngresos = (float) Movimientos::query()
            ->whereBetween('created_at', [$desde, $hasta])
            ->where('tipo', 'Ingreso')
            ->sum('valor');
        $reembolsos = (float) PedidoReembolso::query()
            ->where('estado', 'aprobado')
            ->whereBetween('aprobado_at', [$desde, $hasta])
            ->sum('valor');
        $egresos = (float) Movimientos::query()
            ->whereBetween('created_at', [$desde, $hasta])
            ->where('tipo', 'Egreso')
            ->sum('valor');

        $ingresos = $ingresosVentas + $otrosIngresos - $reembolsos;
        $utilidad = $ingresos - $egresos;

        return [
            'ventas' => (clone $ventas)->count(),
            'ingresos' => (int) round($ingresos),
            'egresos' => (int) round($egresos),
            'utilidad' => (int) round($utilidad),
        ];
    }

    /**
     * @param  array{ventas: int, ingresos: int, egresos: int, utilidad: int}  $real
     * @param  array{ventas: int, ingresos: int, utilidad: int}  $objetivo
     */
    private function armarMensaje(string $titulo, array $real, array $objetivo): string
    {
        $cumplioIngresos = $objetivo['ingresos'] > 0 && $real['ingresos'] >= $objetivo['ingresos'];
        $estado = $objetivo['ingresos'] <= 0
            ? '⚠️ No hay presupuesto cargado para comparar la meta.'
            : ($cumplioIngresos
                ? '✅ Se cumplió la meta de ingresos.'
                : '❌ No se cumplió la meta de ingresos.');

        return implode("\n", [
            '<b>'.$this->e($titulo).'</b>',
            '',
            $this->linea('Ventas', $this->numero($real['ventas']), $this->numero($objetivo['ventas']), false),
            $this->linea('Ingresos', $this->cop($real['ingresos']), $this->cop($objetivo['ingresos']), true, $real['ingresos'], $objetivo['ingresos']),
            $this->linea('Utilidad', $this->cop($real['utilidad']), $this->cop($objetivo['utilidad']), true, $real['utilidad'], $objetivo['utilidad']),
            'Egresos: <b>'.$this->e($this->cop($real['egresos'])).'</b>',
            '',
            $estado,
        ]);
    }

    private function linea(string $etiqueta, string $real, string $objetivo, bool $porcentaje, int $realNumero = 0, int $objetivoNumero = 0): string
    {
        $extra = '';
        if ($porcentaje && $objetivoNumero > 0) {
            $extra = ' ('.round(($realNumero / $objetivoNumero) * 100).'%)';
        }

        return $this->e($etiqueta).': <b>'.$this->e($real).'</b> / '.$this->e($objetivo).$this->e($extra);
    }

    private function cop(int $valor): string
    {
        return '$'.number_format($valor, 0, ',', '.');
    }

    private function numero(int $valor): string
    {
        return number_format($valor, 0, ',', '.');
    }

    private function e(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
