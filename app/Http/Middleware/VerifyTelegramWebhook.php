<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTelegramWebhook
{
    public function handle(Request $request, Closure $next): Response
    {
        $esperado = (string) config('telegram.webhook_secret');

        if ($esperado === '') {
            return response()->json(['message' => 'El webhook de Telegram no está configurado.'], 503);
        }

        $recibido = (string) $request->header('X-Telegram-Bot-Api-Secret-Token');

        if ($recibido === '' || ! hash_equals($esperado, $recibido)) {
            return response()->json(['message' => 'Webhook de Telegram no autorizado.'], 401);
        }

        return $next($request);
    }
}
