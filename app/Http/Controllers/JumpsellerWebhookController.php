<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessJumpsellerPaidOrder;
use App\Models\JumpsellerWebhookEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class JumpsellerWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $eventName = (string) $request->header('Jumpseller-Event');
        $order = $request->input('order');
        $orderId = is_array($order) ? filter_var($order['id'] ?? null, FILTER_VALIDATE_INT) : false;

        if ($eventName !== 'order_paid') {
            return response()->json(['message' => 'Evento de Jumpseller no soportado.'], 422);
        }

        if ($orderId === false || $orderId < 1) {
            return response()->json(['message' => 'El pedido de Jumpseller no es válido.'], 422);
        }

        $storeCode = (string) $request->header('Jumpseller-Store-Code');
        $event = JumpsellerWebhookEvent::firstOrCreate(
            [
                'store_code' => $storeCode,
                'event' => $eventName,
                'external_order_id' => $orderId,
            ],
            [
                'payload' => $request->all(),
                'status' => 'received',
                'received_at' => now(),
            ]
        );

        if ($event->status === 'processed') {
            return response()->json(['message' => 'Evento procesado anteriormente.'], 200);
        }

        if ($event->wasRecentlyCreated || $event->status === 'failed') {
            if ($event->status === 'failed') {
                $event->update(['status' => 'received', 'error' => null]);
            }

            ProcessJumpsellerPaidOrder::dispatch($event->id);
        } else {
            Log::info('Webhook duplicado de Jumpseller ignorado.', ['event_id' => $event->id]);
        }

        return response()->json(['message' => 'Evento recibido.'], 202);
    }
}
