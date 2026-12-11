<?php

namespace App\Services;

use App\Models\InstalacionEvidencia;
use App\Models\Notificaciones;
use App\Models\Pedido;
use App\Models\PedidoPago;
use App\Models\PedidoReembolso;
use App\Models\PuntosCanje;
use App\Models\PuntosEvidencia;

class TelegramPendientesService
{
    private const LIMITE = 5;

    public function texto(): string
    {
        $bloques = array_filter([
            $this->pedidosPagadosSinEntregar(),
            $this->pagosPorAprobar(),
            $this->reembolsosPorAprobar(),
            $this->garantiasPorRevisar(),
            $this->evidenciasPuntos(),
            $this->canjesPorEntregar(),
            $this->notificacionesPanel(),
        ]);

        if ($bloques === []) {
            return "✅ <b>Nada pendiente</b>\nTodo al día.";
        }

        return implode("\n\n", array_merge(['<b>⏳ Pendientes</b>'], $bloques));
    }

    private function pedidosPagadosSinEntregar(): ?string
    {
        $consulta = Pedido::query()
            ->where('estado_pago', 'pagado')
            ->whereIn('estado_entrega', ['pendiente', 'parcial'])
            ->whereNotIn('estado', ['cancelado', 'reembolsado'])
            ->orderByDesc('id');

        return $this->bloque(
            'Pedidos pagados sin entregar',
            (clone $consulta)->count(),
            (clone $consulta)->limit(self::LIMITE)->get(['id', 'codigo', 'total', 'estado_entrega'])->map(
                fn (Pedido $pedido) => $this->e(($pedido->codigo ?: 'Pedido #'.$pedido->id).' · '.$this->cop((int) $pedido->total).' · '.$pedido->estado_entrega)
            )->all()
        );
    }

    private function pagosPorAprobar(): ?string
    {
        $consulta = PedidoPago::query()
            ->where('estado', 'pendiente')
            ->with('pedido:id,codigo')
            ->latest('id');

        return $this->bloque(
            'Pagos por aprobar',
            (clone $consulta)->count(),
            (clone $consulta)->limit(self::LIMITE)->get()->map(
                fn (PedidoPago $pago) => $this->e(($pago->pedido?->codigo ?: 'Pedido #'.$pago->pedido_id).' · '.$this->cop((int) $pago->valor_bruto))
            )->all()
        );
    }

    private function reembolsosPorAprobar(): ?string
    {
        $consulta = PedidoReembolso::query()
            ->where('estado', 'pendiente')
            ->with('pedido:id,codigo')
            ->latest('id');

        return $this->bloque(
            'Reembolsos por aprobar',
            (clone $consulta)->count(),
            (clone $consulta)->limit(self::LIMITE)->get()->map(
                fn (PedidoReembolso $reembolso) => $this->e(($reembolso->pedido?->codigo ?: 'Pedido #'.$reembolso->pedido_id).' · '.$this->cop((int) $reembolso->valor))
            )->all()
        );
    }

    private function garantiasPorRevisar(): ?string
    {
        return $this->bloque(
            'Garantías por revisar',
            InstalacionEvidencia::query()->where('estado', 'en_revision')->count()
        );
    }

    private function evidenciasPuntos(): ?string
    {
        return $this->bloque(
            'Evidencias Mr Puntos',
            PuntosEvidencia::query()->where('estado', 'en_revision')->count()
        );
    }

    private function canjesPorEntregar(): ?string
    {
        return $this->bloque(
            'Canjes por entregar',
            PuntosCanje::query()->where('estado', 'pendiente')->count()
        );
    }

    private function notificacionesPanel(): ?string
    {
        $consulta = Notificaciones::query()->latest('id');

        return $this->bloque(
            'Avisos del panel',
            (clone $consulta)->count(),
            (clone $consulta)->limit(self::LIMITE)->get(['tipo', 'juego'])->map(
                function (Notificaciones $aviso) {
                    $texto = (string) $aviso->tipo;
                    if (filled($aviso->juego)) {
                        $texto .= ' · '.$aviso->juego;
                    }

                    return $this->e($texto);
                }
            )->all()
        );
    }

    /**
     * @param  list<string>  $items
     */
    private function bloque(string $titulo, int $total, array $items = []): ?string
    {
        if ($total === 0) {
            return null;
        }

        $lineas = ['<b>'.$this->e($titulo).'</b> ('.$total.')'];
        foreach ($items as $item) {
            $lineas[] = '• '.$item;
        }
        if ($items !== [] && $total > count($items)) {
            $lineas[] = '… y '.($total - count($items)).' más';
        }

        return implode("\n", $lineas);
    }

    private function cop(int $valor): string
    {
        return '$'.number_format($valor, 0, ',', '.');
    }

    private function e(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
