<?php

namespace App\Http\Controllers;

use App\Services\TelegramComandosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, TelegramComandosService $comandos): JsonResponse
    {
        try {
            $comandos->procesar($request->all());
        } catch (\Throwable $excepcion) {
            Log::warning('Error al procesar un comando de Telegram: '.$excepcion->getMessage());
        }

        return response()->json(['ok' => true]);
    }
}
