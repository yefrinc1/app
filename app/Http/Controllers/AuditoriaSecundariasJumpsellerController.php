<?php

namespace App\Http\Controllers;

use App\Services\AuditoriaSecundariasJumpsellerService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AuditoriaSecundariasJumpsellerController extends Controller
{
    public function __construct(private AuditoriaSecundariasJumpsellerService $auditoria)
    {
        $this->middleware('can:inventario.consultar');
    }

    public function index(Request $request): Response
    {
        $filtros = array_merge(['buscar' => '', 'estado' => 'pendientes'], $request->validate([
            'buscar' => ['nullable', 'string', 'max:150'],
            'estado' => ['nullable', 'in:pendientes,agregar_secundaria,quitar_secundaria,sin_producto,producto_inactivo,correcto,todos'],
            'actualizar' => ['nullable', 'boolean'],
        ]));
        $filtros['buscar'] = trim((string) $filtros['buscar']);
        $filtros['estado'] = $filtros['estado'] ?: 'pendientes';

        try {
            $resultado = $this->auditoria->analizar($request->boolean('actualizar'));
            $filas = $resultado['filas']
                ->when($filtros['buscar'] !== '', fn ($items) => $items->filter(
                    fn (array $fila) => str_contains(mb_strtolower($fila['juego']), mb_strtolower($filtros['buscar']))
                ))
                ->when($filtros['estado'] === 'pendientes', fn ($items) => $items->where('estado', '!=', 'correcto'))
                ->when(! in_array($filtros['estado'], ['pendientes', 'todos'], true), fn ($items) => $items->where('estado', $filtros['estado']))
                ->values();

            $pagina = max(1, (int) $request->input('page', 1));
            $paginador = new LengthAwarePaginator(
                $filas->forPage($pagina, 20)->values(),
                $filas->count(),
                20,
                $pagina,
                ['path' => $request->url(), 'query' => $request->except('actualizar')]
            );

            return Inertia::render('Inventario/AuditoriaSecundarias', [
                'resultados' => $paginador,
                'resumen' => $resultado['resumen'],
                'filtros' => $filtros,
                'consultado_at' => $resultado['consultado_at'],
                'error' => null,
            ]);
        } catch (Throwable $error) {
            report($error);

            return Inertia::render('Inventario/AuditoriaSecundarias', [
                'resultados' => new LengthAwarePaginator([], 0, 20, 1, ['path' => $request->url()]),
                'resumen' => ['agregar' => 0, 'quitar' => 0, 'sin_producto' => 0, 'correctos' => 0, 'pendientes' => 0],
                'filtros' => $filtros,
                'consultado_at' => null,
                'error' => 'No se pudo consultar Jumpseller. Revisa la conexión y la configuración de opciones antes de volver a intentar.',
            ]);
        }
    }
}
