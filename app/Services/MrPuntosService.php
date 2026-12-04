<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\PuntosCanje;
use App\Models\PuntosEvidencia;
use App\Models\PuntosMision;
use App\Models\PuntosMovimiento;
use App\Models\PuntosProgreso;
use App\Models\PuntosRecompensa;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MrPuntosService
{
    public function saldo(int $clienteId): int
    {
        return (int) PuntosMovimiento::query()->where('cliente_id', $clienteId)->sum('puntos');
    }

    public function otorgar(int $clienteId, string $codigoMision, string $clave, ?string $descripcion = null, array $metadata = []): bool
    {
        $mision = PuntosMision::query()->where('codigo', $codigoMision)->where('activa', true)
            ->where(fn ($q) => $q->whereNull('inicia_at')->orWhere('inicia_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('termina_at')->orWhere('termina_at', '>=', now()))
            ->first();
        if (! $mision || $mision->requiere_evidencia) return false;

        return DB::table('puntos_movimientos')->insertOrIgnore([
            'cliente_id'=>$clienteId,'mision_id'=>$mision->id,'canje_id'=>null,'puntos'=>$mision->puntos,
            'tipo'=>'ganado','descripcion'=>$descripcion ?: $mision->titulo,'clave_idempotencia'=>$clave,
            'metadata'=>$metadata ? json_encode($metadata) : null,'creado_por'=>null,'created_at'=>now(),'updated_at'=>now(),
        ]) > 0;
    }

    public function registrarVisita(Cliente $cliente): bool
    {
        $fecha = now('America/Bogota')->toDateString();
        return $this->completarParaReclamar($cliente->id, 'visita_diaria', "visita:{$cliente->id}:{$fecha}");
    }

    public function registrarOferta(Cliente $cliente): bool
    {
        $fecha = now('America/Bogota')->toDateString();
        return $this->completarParaReclamar($cliente->id, 'ver_oferta', "oferta:{$cliente->id}:{$fecha}");
    }

    public function completarParaReclamar(int $clienteId, string $codigoMision, string $clave, array $metadata = [], string $origen = 'mision', bool $permitirEvidencia = false): bool
    {
        $mision = PuntosMision::query()->where('codigo', $codigoMision)->where('activa', true)->first();
        if (! $mision || ($mision->requiere_evidencia && ! $permitirEvidencia)) return false;

        return DB::table('puntos_progresos')->insertOrIgnore([
            'cliente_id'=>$clienteId,'mision_id'=>$mision->id,'clave_periodo'=>$clave,
            'estado'=>'disponible','origen'=>$origen,'metadata'=>$metadata ? json_encode($metadata) : null,
            'completado_at'=>now(),'reclamado_at'=>null,'created_at'=>now(),'updated_at'=>now(),
        ]) > 0;
    }

    public function registrarCompraAprobada(Pedido $pedido): int
    {
        $pedido->loadMissing('detalles');
        $registrados = 0;
        foreach ($pedido->detalles as $detalle) {
            for ($unidad = 1; $unidad <= max(1, (int) $detalle->cantidad); $unidad++) {
                $motivo = "Compra aprobada: {$detalle->juego} ({$pedido->codigo})";
                $registrados += (int) $this->completarParaReclamar(
                    $pedido->cliente_id,
                    'compra_aprobada',
                    "compra:{$pedido->id}:{$detalle->id}:{$unidad}",
                    ['motivo'=>$motivo,'pedido_id'=>$pedido->id,'detalle_id'=>$detalle->id,'juego'=>$detalle->juego],
                    'aprobacion'
                );
            }
        }
        return $registrados;
    }

    public function reclamar(Cliente $cliente, PuntosMision $mision): array
    {
        $progreso = PuntosProgreso::query()->where('cliente_id',$cliente->id)->where('mision_id',$mision->id)
            ->where('estado','disponible')->latest('completado_at')->first();
        if (! $progreso) throw ValidationException::withMessages(['mision'=>'Esta misión todavía no está lista para reclamar o ya recibiste los puntos.']);
        return $this->reclamarProgreso($cliente, $progreso);
    }

    public function reclamarProgreso(Cliente $cliente, PuntosProgreso $progreso): array
    {
        return DB::transaction(function () use ($cliente, $progreso) {
            Cliente::query()->lockForUpdate()->findOrFail($cliente->id);
            $progreso = PuntosProgreso::query()->with('mision')->whereKey($progreso->id)
                ->where('cliente_id',$cliente->id)->where('estado','disponible')->lockForUpdate()->first();
            if (! $progreso) throw ValidationException::withMessages(['mision'=>'Estos puntos ya fueron reclamados o no pertenecen a tu cuenta.']);
            $motivo = $progreso->metadata['motivo'] ?? $progreso->mision->titulo;

            PuntosMovimiento::create([
                'cliente_id'=>$cliente->id,'mision_id'=>$progreso->mision_id,'puntos'=>$progreso->mision->puntos,
                'tipo'=>'ganado','descripcion'=>$motivo,'clave_idempotencia'=>'progreso:'.$progreso->id,
            ]);
            $progreso->update(['estado'=>'reclamado','reclamado_at'=>now()]);
            return ['puntos'=>(int)$progreso->mision->puntos,'saldo'=>$this->saldo($cliente->id),'motivo'=>$motivo];
        });
    }

    public function canjear(Cliente $cliente, PuntosRecompensa $recompensa): PuntosCanje
    {
        return DB::transaction(function () use ($cliente, $recompensa) {
            $recompensa = PuntosRecompensa::query()->lockForUpdate()->findOrFail($recompensa->id);
            if (! $recompensa->activa || ($recompensa->stock !== null && $recompensa->stock < 1)) {
                throw ValidationException::withMessages(['recompensa'=>'Esta recompensa ya no está disponible.']);
            }
            Cliente::query()->lockForUpdate()->findOrFail($cliente->id);
            if ($this->saldo($cliente->id) < $recompensa->costo_puntos) {
                throw ValidationException::withMessages(['recompensa'=>'No tienes suficientes MR Puntos para este premio.']);
            }
            $canje = PuntosCanje::create(['cliente_id'=>$cliente->id,'recompensa_id'=>$recompensa->id,'puntos'=>$recompensa->costo_puntos,'estado'=>'pendiente']);
            PuntosMovimiento::create([
                'cliente_id'=>$cliente->id,'canje_id'=>$canje->id,'puntos'=>-$recompensa->costo_puntos,
                'tipo'=>'canje','descripcion'=>'Canje: '.$recompensa->nombre,'clave_idempotencia'=>'canje:'.$canje->id,
            ]);
            if ($recompensa->stock !== null) $recompensa->decrement('stock');
            return $canje;
        });
    }

    public function aprobarEvidencia(PuntosEvidencia $evidencia, int $usuarioId): void
    {
        DB::transaction(function () use ($evidencia, $usuarioId) {
            $evidencia = PuntosEvidencia::query()->lockForUpdate()->with('mision')->findOrFail($evidencia->id);
            if ($evidencia->estado !== 'en_revision') throw ValidationException::withMessages(['evidencia'=>'Esta evidencia ya fue revisada.']);
            $evidencia->update(['estado'=>'aprobada','revisado_por'=>$usuarioId,'revisado_at'=>now(),'motivo_rechazo'=>null]);
            $this->completarParaReclamar(
                $evidencia->cliente_id,
                $evidencia->mision->codigo,
                'evidencia:'.$evidencia->id,
                ['motivo'=>'Evidencia aprobada: '.$evidencia->mision->titulo,'evidencia_id'=>$evidencia->id],
                'aprobacion',
                true
            );
        });
    }

    public function cancelarCanje(PuntosCanje $canje, int $usuarioId, ?string $notas): void
    {
        DB::transaction(function () use ($canje, $usuarioId, $notas) {
            $canje = PuntosCanje::query()->lockForUpdate()->with('recompensa')->findOrFail($canje->id);
            if ($canje->estado !== 'pendiente') throw ValidationException::withMessages(['canje'=>'Sólo se pueden cancelar canjes pendientes.']);
            $canje->update(['estado'=>'cancelado','cancelado_at'=>now(),'notas'=>$notas]);
            PuntosMovimiento::create([
                'cliente_id'=>$canje->cliente_id,'canje_id'=>$canje->id,'puntos'=>$canje->puntos,'tipo'=>'reversion',
                'descripcion'=>'Devolución de canje: '.$canje->recompensa->nombre,
                'clave_idempotencia'=>'canje-reversion:'.$canje->id,'creado_por'=>$usuarioId,
            ]);
            if ($canje->recompensa->stock !== null) $canje->recompensa->increment('stock');
        });
    }
}
