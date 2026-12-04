<?php

namespace App\Services;

use App\Models\PortalOfertaJumpseller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PortalOfertasJumpsellerService
{
    public function __construct(private JumpsellerApiService $jumpseller)
    {
    }

    public function sincronizar(): array
    {
        $productos = $this->productosEnOferta();
        $ahora = now();
        $filas = collect($productos)
            ->flatMap(fn (array $item) => $this->mapearProducto($item, $ahora))
            ->values();

        DB::transaction(function () use ($filas, $ahora) {
            PortalOfertaJumpseller::query()->update(['activo' => false]);

            $filas->chunk(200)->each(function ($grupo) use ($ahora) {
                PortalOfertaJumpseller::query()->upsert(
                    $grupo->all(),
                    ['jumpseller_product_id', 'jumpseller_variant_id'],
                    [
                        'nombre', 'imagen', 'tipo_cuenta', 'consola', 'precio',
                        'precio_comparacion', 'url', 'activo', 'sincronizado_at', 'updated_at',
                    ]
                );
            });
        });

        return [
            'productos' => collect($productos)->count(),
            'ofertas' => $filas->count(),
            'sincronizado_at' => $ahora,
        ];
    }

    private function productosEnOferta(): array
    {
        $conteo = $this->jumpseller->getProductosOfertaCount();
        $total = (int) ($conteo['count'] ?? 0);
        $porPagina = 100;
        $productos = [];

        for ($pagina = 1; $pagina <= (int) ceil($total / $porPagina); $pagina++) {
            array_push($productos, ...($this->jumpseller->getProductosOferta($porPagina, $pagina) ?: []));
        }

        return $productos;
    }

    private function mapearProducto(array $item, $ahora): array
    {
        $producto = $item['product'] ?? $item;
        $productoId = (int) ($producto['id'] ?? 0);
        $nombre = $this->nombrePublico((string) ($producto['name'] ?? ''));

        if ($productoId <= 0 || $nombre === '' || ($producto['status'] ?? 'available') === 'disabled') {
            return [];
        }

        $imagen = $producto['images'][0]['url'] ?? null;
        $urlProducto = PortalOfertaJumpseller::urlPublica($producto['url'] ?? $producto['permalink'] ?? null);
        $variantes = collect($producto['variants'] ?? []);

        if ($variantes->isEmpty()) {
            return [[
                'jumpseller_product_id' => $productoId,
                'jumpseller_variant_id' => 0,
                'nombre' => $nombre,
                'imagen' => $imagen,
                'tipo_cuenta' => null,
                'consola' => null,
                'precio' => (float) ($producto['price'] ?? 0),
                'precio_comparacion' => $this->precioOpcional($producto['compare_at_price'] ?? null),
                'url' => $urlProducto,
                'activo' => true,
                'sincronizado_at' => $ahora,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]];
        }

        return $variantes->map(function (array $variante) use ($productoId, $nombre, $imagen, $urlProducto, $ahora) {
            [$tipo, $consola] = $this->opcionesVariante($variante['options'] ?? []);
            $varianteId = (int) ($variante['id'] ?? 0);

            return [
                'jumpseller_product_id' => $productoId,
                'jumpseller_variant_id' => $varianteId,
                'nombre' => $nombre,
                'imagen' => $variante['image']['url'] ?? $imagen,
                'tipo_cuenta' => $tipo,
                'consola' => $consola,
                'precio' => (float) ($variante['price'] ?? $producto['price'] ?? 0),
                'precio_comparacion' => $this->precioOpcional($variante['compare_at_price'] ?? $producto['compare_at_price'] ?? null),
                'url' => $this->urlVariante($urlProducto, $varianteId),
                'activo' => true,
                'sincronizado_at' => $ahora,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        })->filter(fn (array $fila) => $fila['jumpseller_variant_id'] > 0 && $fila['precio'] > 0)->values()->all();
    }

    private function opcionesVariante(array $opciones): array
    {
        $idCuenta = (int) config('services.jumpseller.options.account');
        $idPrimaria = (int) config('services.jumpseller.options.primary');
        $idSecundaria = (int) config('services.jumpseller.options.secondary');
        $idConsola = (int) config('services.jumpseller.options.console');
        $idPs4 = (int) config('services.jumpseller.options.ps4');
        $idPs5 = (int) config('services.jumpseller.options.ps5');
        $tipo = null;
        $consola = null;

        foreach ($opciones as $opcion) {
            $opcionId = (int) ($opcion['product_option_id'] ?? 0);
            $valorId = (int) ($opcion['product_option_value_id'] ?? 0);

            if ($opcionId === $idCuenta) {
                $tipo = match ($valorId) {
                    $idPrimaria => 'Primaria',
                    $idSecundaria => 'Secundaria',
                    default => null,
                };
            }

            if ($opcionId === $idConsola) {
                $consola = match ($valorId) {
                    $idPs4 => 'PS4',
                    $idPs5 => 'PS5',
                    default => null,
                };
            }
        }

        return [$tipo, $consola];
    }

    private function nombrePublico(string $nombre): string
    {
        $nombre = preg_replace('/\b(pre[\s-]?venta|reserva)\b[:\s-]*/iu', '', trim($nombre)) ?? '';

        return trim(preg_replace('/\s+/', ' ', $nombre) ?? '', " \t\n\r\0\x0B-–—:");
    }

    private function precioOpcional(mixed $precio): ?float
    {
        return $precio !== null && $precio !== '' && (float) $precio > 0 ? (float) $precio : null;
    }

    private function urlVariante(?string $url, int $varianteId): ?string
    {
        if (! $url || $varianteId <= 0 || Str::contains($url, 'variant_id=')) {
            return $url;
        }

        return $url.(Str::contains($url, '?') ? '&' : '?').'variant_id='.$varianteId;
    }
}
