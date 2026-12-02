<?php

namespace App\Jobs;

use App\Models\JumpsellerWebhookEvent;
use App\Models\Notificaciones;
use App\Services\JumpsellerPaidOrderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use Throwable;

class ProcessJumpsellerPaidOrder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [30, 120, 300, 900];

    public function __construct(public readonly int $eventId) {}

    public function handle(JumpsellerPaidOrderService $service): void
    {
        $event = JumpsellerWebhookEvent::find($this->eventId);
        if (! $event || $event->status === 'processed') {
            return;
        }

        $event->update([
            'status' => 'processing',
            'attempts' => $event->attempts + 1,
            'error' => null,
        ]);

        try {
            $service->process($event->fresh());
        } catch (Throwable $exception) {
            $event->update([
                'status' => 'failed',
                'error' => Str::limit($exception->getMessage(), 5000),
            ]);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $event = JumpsellerWebhookEvent::find($this->eventId);
        if (! $event) {
            return;
        }

        $message = $exception?->getMessage() ?: $event->error ?: 'Error desconocido.';
        $event->update([
            'status' => 'failed',
            'error' => Str::limit($message, 5000),
        ]);

        Notificaciones::create([
            'tipo' => 'jumpseller_webhook_error',
            'mensaje' => Str::limit(
                "No se pudo crear el pedido Jumpseller #{$event->external_order_id}: {$message}",
                255
            ),
        ]);
    }
}
