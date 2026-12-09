<?php

namespace App\Services;

use App\Models\CorreoJuego;
use App\Models\PortalOfertaJumpseller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

class AuditoriaSecundariasJumpsellerService
{
    private const CACHE_KEY = 'inventario:jumpseller:auditoria-secundarias:v1';

    public function __construct(private JumpsellerApiService $jumpseller) {}

    public function analizar(bool $actualizar = false): array
    {
        $catalogo = $actualizar
            ? $this->actualizarCatalogo()
            : Cache::remember(self::CACHE_KEY, now()->addMinutes(15), fn () => $this->consultarCatalogo());

        $inventario = $this->inventario()->keyBy('clave');
        $productos = collect($catalogo['productos'])->keyBy('clave');
        $claves = $inventario->keys()->merge($productos->keys())->unique();

        $filas = $claves->map(function (string $clave) use ($inventario, $productos) {
            $stock = $inventario->get($clave);
            $producto = $productos->get($clave);
            $disponibles = (int) ($stock['secundarias_disponibles'] ?? 0);
            $activo = (bool) ($producto['activo'] ?? false);
            $ofreceSecundaria = $activo && (bool) ($producto['ofrece_secundaria'] ?? false);

            $estado = match (true) {
                $disponibles > 0 && ! $producto => 'sin_producto',
                $disponibles > 0 && ! $activo => 'producto_inactivo',
                $disponibles > 0 && ! $ofreceSecundaria => 'agregar_secundaria',
                $disponibles === 0 && $ofreceSecundaria => 'quitar_secundaria',
                default => 'correcto',
            };

            return [
                'clave' => $clave,
                'juego' => $stock['juego'] ?? $producto['nombre'] ?? $clave,
                'estado' => $estado,
                'cuentas_activas' => (int) ($stock['cuentas_activas'] ?? 0),
                'primarias_completas' => (int) ($stock['primarias_completas'] ?? 0),
                'secundarias_disponibles' => $disponibles,
                'secundarias_ocupadas' => (int) ($stock['secundarias_ocupadas'] ?? 0),
                'existe_jumpseller' => (bool) $producto,
                'producto_activo' => $activo,
                'ofrece_secundaria' => $ofreceSecundaria,
                'jumpseller_ids' => $producto['ids'] ?? [],
                'url' => $producto['url'] ?? null,
                'imagen' => $producto['imagen'] ?? null,
            ];
        })->sortBy(fn (array $fila) => [
            array_search($fila['estado'], ['quitar_secundaria', 'agregar_secundaria', 'sin_producto', 'producto_inactivo', 'correcto'], true),
            Str::lower($fila['juego']),
        ])->values();

        return [
            'filas' => $filas,
            'consultado_at' => $catalogo['consultado_at'],
            'resumen' => [
                'agregar' => $filas->where('estado', 'agregar_secundaria')->count(),
                'quitar' => $filas->where('estado', 'quitar_secundaria')->count(),
                'sin_producto' => $filas->whereIn('estado', ['sin_producto', 'producto_inactivo'])->count(),
                'correctos' => $filas->where('estado', 'correcto')->count(),
                'pendientes' => $filas->where('estado', '!=', 'correcto')->count(),
            ],
        ];
    }

    private function actualizarCatalogo(): array
    {
        $catalogo = $this->consultarCatalogo();
        Cache::put(self::CACHE_KEY, $catalogo, now()->addMinutes(15));

        return $catalogo;
    }

    private function consultarCatalogo(): array
    {
        $opcionCuenta = (int) config('services.jumpseller.options.account');
        $valorPrimaria = (int) config('services.jumpseller.options.primary');
        $valorSecundaria = (int) config('services.jumpseller.options.secondary');

        if (! $opcionCuenta || ! $valorPrimaria || ! $valorSecundaria) {
            throw new RuntimeException('Falta configurar las opciones de cuenta primaria y secundaria de Jumpseller.');
        }

        $total = (int) ($this->jumpseller->getProudctoAllCount()['count'] ?? 0);
        $productos = [];
        $porPagina = 100;

        for ($pagina = 1; $pagina <= (int) ceil($total / $porPagina); $pagina++) {
            array_push($productos, ...($this->jumpseller->getProductoAll($porPagina, $pagina) ?: []));
        }

        $productos = collect($productos)
            ->map(function (array $item) use ($opcionCuenta, $valorPrimaria, $valorSecundaria) {
                $producto = $item['product'] ?? $item;
                $nombre = trim((string) ($producto['name'] ?? ''));
                $valoresCuenta = collect($producto['variants'] ?? [])
                    ->flatMap(fn (array $variante) => $variante['options'] ?? [])
                    ->filter(fn (array $opcion) => (int) ($opcion['product_option_id'] ?? 0) === $opcionCuenta)
                    ->map(fn (array $opcion) => (int) ($opcion['product_option_value_id'] ?? 0))
                    ->unique();

                if (
                    ! ($producto['id'] ?? null)
                    || $nombre === ''
                    || (! $valoresCuenta->contains($valorPrimaria) && ! $valoresCuenta->contains($valorSecundaria))
                ) {
                    return null;
                }

                return [
                    'clave' => $this->normalizar($nombre),
                    'nombre' => $nombre,
                    'id' => (int) $producto['id'],
                    'activo' => ($producto['status'] ?? 'available') !== 'disabled',
                    'ofrece_secundaria' => $valoresCuenta->contains($valorSecundaria),
                    'url' => PortalOfertaJumpseller::urlPublica($producto['url'] ?? $producto['permalink'] ?? null),
                    'imagen' => $producto['images'][0]['url'] ?? null,
                ];
            })
            ->filter()
            ->groupBy('clave')
            ->map(function (Collection $coincidencias, string $clave) {
                $activos = $coincidencias->where('activo', true);
                $referencia = $activos->first() ?? $coincidencias->first();

                return [
                    'clave' => $clave,
                    'nombre' => $referencia['nombre'],
                    'ids' => $coincidencias->pluck('id')->values()->all(),
                    'activo' => $activos->isNotEmpty(),
                    'ofrece_secundaria' => $activos->contains('ofrece_secundaria', true),
                    'url' => $referencia['url'],
                    'imagen' => $referencia['imagen'],
                ];
            })->values()->all();

        return ['productos' => $productos, 'consultado_at' => now()->toIso8601String()];
    }

    private function inventario(): Collection
    {
        return CorreoJuego::query()
            ->whereNotNull('juego')
            ->where('juego', '!=', '')
            ->where('disponible', true)
            ->select('juego')
            ->selectRaw('COUNT(*) AS cuentas_activas')
            ->selectRaw('SUM(CASE WHEN primaria_ps4 = 2 AND primaria_ps5 = 2 THEN 1 ELSE 0 END) AS primarias_completas')
            ->selectRaw('SUM(CASE WHEN primaria_ps4 = 2 AND primaria_ps5 = 2 AND secundaria = 0 THEN 1 ELSE 0 END) AS secundarias_disponibles')
            ->selectRaw('SUM(CASE WHEN primaria_ps4 = 2 AND primaria_ps5 = 2 AND secundaria > 0 THEN 1 ELSE 0 END) AS secundarias_ocupadas')
            ->groupBy('juego')
            ->get()
            ->map(fn ($fila) => [
                'clave' => $this->normalizar($fila->juego),
                'juego' => $fila->juego,
                'cuentas_activas' => (int) $fila->cuentas_activas,
                'primarias_completas' => (int) $fila->primarias_completas,
                'secundarias_disponibles' => (int) $fila->secundarias_disponibles,
                'secundarias_ocupadas' => (int) $fila->secundarias_ocupadas,
            ]);
    }

    private function normalizar(string $nombre): string
    {
        return Str::lower(trim(preg_replace('/\s+/u', ' ', $nombre) ?? $nombre));
    }
}
