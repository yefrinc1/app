<?php

namespace App\Http\Middleware;

use App\Services\MrPuntosService;
use Closure;
use Illuminate\Http\Request;

class RegistrarVisitaMrPuntos
{
    public function handle(Request $request, Closure $next)
    {
        try {
            $cliente = $request->user()?->cliente;
            if ($cliente) app(MrPuntosService::class)->registrarVisita($cliente);
        } catch (\Throwable $error) {
            report($error);
        }

        return $next($request);
    }
}
