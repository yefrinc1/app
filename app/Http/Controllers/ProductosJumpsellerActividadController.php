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
        $datos = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ], [
            'ids.required' => 'Selecciona al menos un producto.',
            'ids.min' => 'Selecciona al menos un producto.',
        ]);

        $desactivados = 0;
        $fallidos = [];

        foreach ($datos['ids'] as $id) {
            try {
                $jumpseller->updateProducto($id, [
                    'product' => ['status' => 'disabled'],
                ]);
                $desactivados++;
            } catch (Throwable $exception) {
                $fallidos[] = $id;
                Log::error('No se pudo desactivar un producto en Jumpseller.', [
                    'producto_id' => $id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if ($desactivados === 0) {
            return back()->with('mensaje', 'No se pudo desactivar ninguno de los productos seleccionados.')
                ->with('tipo', 'error');
        }

        $mensaje = "Se desactivaron {$desactivados} producto(s) en Jumpseller sin eliminarlos.";
        if ($fallidos !== []) {
            $mensaje .= ' No se pudieron procesar '.count($fallidos).' producto(s).';
        }

        return back()->with('mensaje', $mensaje)->with('tipo', $fallidos === [] ? 'success' : 'warning');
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

        return [
            'id' => (int) $id,
            'nombre' => $nombre,
            'imagen' => $producto['images'][0]['url'] ?? null,
            'estado' => $producto['status'] ?? 'available',
            'ventas' => $ventas[$this->normalizar($nombre)] ?? 0,
            'precio' => $producto['price'] ?? null,
            'url' => $producto['url'] ?? null,
        ];
    }

    private function normalizar(?string $nombre): string
    {
        return mb_strtolower(trim((string) $nombre), 'UTF-8');
    }
}
