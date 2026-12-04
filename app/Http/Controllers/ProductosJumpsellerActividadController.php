<?php

namespace App\Http\Controllers;

use App\Models\Ventas;
use App\Services\JumpsellerApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ProductosJumpsellerActividadController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:integraciones.productos.desactivar');
    }

    public function index(JumpsellerApiService $jumpseller): Response
    {
        try {
            $productos = $this->productos($jumpseller);
            $ventas = $this->ventasPorJuego();
            $resultado = collect($productos)
                ->map(fn (array $item) => $this->mapearProducto($item, $ventas))
                ->filter()
                ->sort(function (array $primero, array $segundo) {
                    $porVentas = ($primero['ventas'] > 0 ? 1 : 0) <=> ($segundo['ventas'] > 0 ? 1 : 0);

                    return $porVentas !== 0
                        ? $porVentas
                        : strnatcasecmp($primero['nombre'], $segundo['nombre']);
                })
                ->values();

            return Inertia::render('ProductosJumpseller/Actividad', [
                'productos' => $resultado,
                'resumen' => [
                    'total' => $resultado->count(),
                    'sin_ventas' => $resultado->where('ventas', 0)->count(),
                    'con_ventas' => $resultado->where('ventas', '>', 0)->count(),
                    'desactivados' => $resultado->where('estado', 'disabled')->count(),
                ],
                'error' => null,
                'mensaje' => session('mensaje'),
                'tipo' => session('tipo', 'success'),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return Inertia::render('ProductosJumpseller/Actividad', [
                'productos' => [],
                'resumen' => ['total' => 0, 'sin_ventas' => 0, 'con_ventas' => 0, 'desactivados' => 0],
                'error' => 'No se pudieron consultar los productos de Jumpseller. Revisa la conexión y vuelve a intentar.',
                'mensaje' => null,
                'tipo' => 'error',
            ]);
        }
    }

    public function desactivar(Request $request, JumpsellerApiService $jumpseller)
    {
        $datos = $this->validarIds($request);

        return $this->actualizarEstado(
            $datos['ids'],
            'disabled',
            'desactivar',
            'desactivaron',
            $jumpseller,
        );
    }

    public function activar(Request $request, JumpsellerApiService $jumpseller)
    {
        $datos = $this->validarIds($request);

        return $this->actualizarEstado(
            $datos['ids'],
            'available',
            'activar',
            'activaron',
            $jumpseller,
        );
    }

    private function actualizarEstado(
        array $ids,
        string $estado,
        string $accion,
        string $accionPlural,
        JumpsellerApiService $jumpseller,
    ) {
        $procesados = 0;
        $fallidos = [];

        foreach ($ids as $id) {
            try {
                $jumpseller->updateProducto($id, [
                    'product' => ['status' => $estado],
                ]);
                $procesados++;
            } catch (Throwable $exception) {
                $fallidos[] = $id;
                Log::error("No se pudo {$accion} un producto en Jumpseller.", [
                    'producto_id' => $id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if ($procesados === 0) {
            return back()->with('mensaje', "No se pudo {$accion} ninguno de los productos seleccionados.")
                ->with('tipo', 'error');
        }

        $mensaje = "Se {$accionPlural} {$procesados} producto(s) en Jumpseller.";
        if ($estado === 'disabled') {
            $mensaje .= ' Se conservaron sin eliminarlos.';
        }
        if ($fallidos !== []) {
            $mensaje .= ' No se pudieron procesar '.count($fallidos).' producto(s).';
        }

        return back()->with('mensaje', $mensaje)->with('tipo', $fallidos === [] ? 'success' : 'warning');
    }

    private function validarIds(Request $request): array
    {
        return $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ], [
            'ids.required' => 'Selecciona al menos un producto.',
            'ids.min' => 'Selecciona al menos un producto.',
        ]);
    }

    private function productos(JumpsellerApiService $jumpseller): array
    {
        $total = (int) ($jumpseller->getProudctoAllCount()['count'] ?? 0);
        $productos = [];
        $porPagina = 100;

        for ($pagina = 1; $pagina <= (int) ceil($total / $porPagina); $pagina++) {
            array_push($productos, ...($jumpseller->getProductoAll($porPagina, $pagina) ?: []));
        }

        return $productos;
    }

    private function ventasPorJuego(): array
    {
        return Ventas::query()
            ->join('correo_juegos', 'ventas.id_correo_juego', '=', 'correo_juegos.id')
            ->whereNotNull('correo_juegos.juego')
            ->select('correo_juegos.juego')
            ->selectRaw('COUNT(ventas.id) as total_ventas')
            ->groupBy('correo_juegos.juego')
            ->get()
            ->mapWithKeys(fn ($fila) => [$this->normalizar($fila->juego) => (int) $fila->total_ventas])
            ->all();
    }

    private function mapearProducto(array $item, array $ventas): ?array
    {
        $producto = $item['product'] ?? $item;
        $id = $producto['id'] ?? null;
        $nombre = trim((string) ($producto['name'] ?? ''));

        if (! $id || $nombre === '') {
            return null;
        }

        $preciosComparacion = collect($producto['variants'] ?? [])
            ->pluck('compare_at_price')
            ->push($producto['compare_at_price'] ?? null)
            ->filter(fn ($precio) => $precio !== null && $precio !== '' && (float) $precio > 0)
            ->map(fn ($precio) => (float) $precio)
            ->unique()
            ->sort()
            ->values()
            ->all();
        $categoriaOfertaId = (int) config('services.jumpseller.offers_category_id');
        $enOferta = $categoriaOfertaId > 0 && collect($producto['categories'] ?? [])
            ->contains(fn ($categoria) => (int) (is_array($categoria) ? ($categoria['id'] ?? 0) : $categoria) === $categoriaOfertaId);

        return [
            'id' => (int) $id,
            'nombre' => $nombre,
            'imagen' => $producto['images'][0]['url'] ?? null,
            'estado' => $producto['status'] ?? 'available',
            'ventas' => $ventas[$this->normalizar($nombre)] ?? 0,
            'precio' => $producto['price'] ?? null,
            'precios_comparacion' => $preciosComparacion,
            'tiene_precio_comparacion' => $preciosComparacion !== [],
            'en_oferta' => $enOferta,
            'url' => $producto['url'] ?? null,
        ];
    }

    private function normalizar(?string $nombre): string
    {
        return mb_strtolower(trim((string) $nombre), 'UTF-8');
    }
}
