<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            'auth.permissions' => fn () => $request->user()
                    ? $request->user()
                        ->getAllPermissions()
                        ->pluck('name')
                        ->values()
                    : [],
            'auth.mr_puntos' => fn () => $request->user()?->hasRole('cliente') && Schema::hasTable('puntos_movimientos')
                ? (int) \App\Models\PuntosMovimiento::query()->where('cliente_id', $request->user()->cliente?->id)->sum('puntos')
                : 0,
            'auth.mr_puntos_pendientes' => fn () => $request->user()?->hasRole('cliente') && Schema::hasTable('puntos_progresos')
                ? \App\Models\PuntosProgreso::query()->where('cliente_id', $request->user()->cliente?->id)
                    ->where('estado', 'disponible')->count()
                : 0,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
            ],
        ];
    }
}
