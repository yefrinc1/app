<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyJumpsellerWebhook
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('services.jumpseller.webhook_token');
        $expectedStore = (string) config('services.jumpseller.store_code');

        if ($token === '' || $expectedStore === '') {
            return response()->json(['message' => 'El webhook de Jumpseller no está configurado.'], 503);
        }

        $signature = (string) $request->header('Jumpseller-Hmac-Sha256');
        $store = (string) $request->header('Jumpseller-Store-Code');
        $calculated = base64_encode(hash_hmac('sha256', $request->getContent(), $token, true));

        if ($store === '' || ! hash_equals($expectedStore, $store)) {
            return response()->json(['message' => 'Tienda de Jumpseller no autorizada.'], 403);
        }

        if ($signature === '' || ! hash_equals($calculated, $signature)) {
            return response()->json(['message' => 'Firma de Jumpseller inválida.'], 401);
        }

        return $next($request);
    }
}
