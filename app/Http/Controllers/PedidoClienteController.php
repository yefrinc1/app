<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\PedidoEntrega;
use App\Models\PedidoHistorial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PedidoClienteController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:clientes.editar');
    }

    public function buscar(Request $request)
    {
        $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);

        return response()->json(
            Cliente::query()
                ->buscar($request->string('q')->toString())
                ->latest('id')
                ->limit(10)
                ->get(['id', 'nombre', 'codigo_pais', 'telefono', 'usuario', 'email'])
        );
    }

    public function update(Request $request, Pedido $pedido)
    {
        $request->validate([
            'cliente_id' => ['required', 'integer', 'exists:clientes,id', 'different:cliente_actual_id'],
            'cliente_actual_id' => ['required', 'integer', 'in:'.$pedido->cliente_id],
        ], [
            'cliente_id.different' => 'Selecciona un cliente diferente al actual.',
            'cliente_actual_id.in' => 'El cliente del pedido cambió. Actualiza la página e inténtalo nuevamente.',
        ]);

        DB::transaction(function () use ($request, $pedido) {
            $pedido = Pedido::query()->with('cliente')->lockForUpdate()->findOrFail($pedido->id);

            if ((int) $pedido->cliente_id !== $request->integer('cliente_actual_id')) {
                throw ValidationException::withMessages([
                    'cliente_actual_id' => 'El cliente del pedido cambió. Actualiza la página e inténtalo nuevamente.',
                ]);
            }

            $this->asegurarSinInventario($pedido);

            $clienteAnterior = $pedido->cliente;
            $clienteNuevo = Cliente::findOrFail($request->integer('cliente_id'));

            if ($clienteAnterior->is($clienteNuevo)) {
                throw ValidationException::withMessages([
                    'cliente_id' => 'Selecciona un cliente diferente al actual.',
                ]);
            }

            $pedido->update(['cliente_id' => $clienteNuevo->id]);

            PedidoHistorial::create([
                'pedido_id' => $pedido->id,
                'usuario_id' => $request->user()->id,
                'evento' => 'cliente_cambiado',
                'descripcion' => "Se cambió el cliente del pedido {$pedido->codigo} de #{$clienteAnterior->id} a #{$clienteNuevo->id}.",
                'datos_anteriores' => ['cliente_id' => $clienteAnterior->id, 'nombre' => $clienteAnterior->nombre],
                'datos_nuevos' => ['cliente_id' => $clienteNuevo->id, 'nombre' => $clienteNuevo->nombre],
            ]);
        });

        return back()->with('success', 'El cliente del pedido fue cambiado correctamente.');
    }

    public function store(Request $request, Pedido $pedido)
    {
        $request->merge([
            'nombre' => $this->texto($request->input('nombre')),
            'codigo_pais' => $this->numeros($request->input('codigo_pais')),
            'telefono' => $this->numeros($request->input('telefono')),
            'usuario' => Cliente::normalizarUsuario($request->input('usuario')),
            'email' => $this->email($request->input('email')),
            'notas' => $this->texto($request->input('notas')),
        ]);

        $datos = $request->validate([
            'cliente_actual_id' => ['required', 'integer', 'in:'.$pedido->cliente_id],
            'nombre' => ['nullable', 'string', 'max:120', 'required_without_all:telefono,usuario,email'],
            'codigo_pais' => ['nullable', 'string', 'max:5', 'regex:/^[0-9]+$/'],
            'telefono' => ['nullable', 'string', 'max:20', 'regex:/^[0-9]+$/', Rule::unique('clientes', 'telefono')->whereNull('deleted_at')],
            'usuario' => ['nullable', 'string', 'max:100', Rule::unique('clientes', 'usuario')->whereNull('deleted_at')],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('clientes', 'email')->whereNull('deleted_at')],
            'notas' => ['nullable', 'string', 'max:2000'],
        ], [
            'nombre.required_without_all' => 'Registra por lo menos el nombre, teléfono, Instagram o correo.',
            'telefono.unique' => 'Ya existe un cliente con este teléfono. Búscalo y selecciónalo.',
            'usuario.unique' => 'Ya existe un cliente con este Instagram. Búscalo y selecciónalo.',
            'email.unique' => 'Ya existe un cliente con este correo. Búscalo y selecciónalo.',
            'cliente_actual_id.in' => 'El cliente del pedido cambió. Actualiza la página e inténtalo nuevamente.',
        ]);

        DB::transaction(function () use ($request, $pedido, $datos) {
            $pedido = Pedido::query()->with('cliente')->lockForUpdate()->findOrFail($pedido->id);

            if ((int) $pedido->cliente_id !== $request->integer('cliente_actual_id')) {
                throw ValidationException::withMessages([
                    'cliente_actual_id' => 'El cliente del pedido cambió. Actualiza la página e inténtalo nuevamente.',
                ]);
            }

            $this->asegurarSinInventario($pedido);
            $clienteAnterior = $pedido->cliente;
            $clienteNuevo = Cliente::create(collect($datos)->except('cliente_actual_id')->all());
            $pedido->update(['cliente_id' => $clienteNuevo->id]);

            PedidoHistorial::create([
                'pedido_id' => $pedido->id,
                'usuario_id' => $request->user()->id,
                'evento' => 'cliente_creado_y_asignado',
                'descripcion' => "Se creó el cliente #{$clienteNuevo->id} y se asignó al pedido {$pedido->codigo} en lugar del cliente #{$clienteAnterior->id}.",
                'datos_anteriores' => ['cliente_id' => $clienteAnterior->id, 'nombre' => $clienteAnterior->nombre],
                'datos_nuevos' => ['cliente_id' => $clienteNuevo->id, 'nombre' => $clienteNuevo->nombre],
            ]);
        });

        return back()->with('success', 'El cliente fue creado y asignado al pedido.');
    }

    private function asegurarSinInventario(Pedido $pedido): void
    {
        $tieneInventario = $pedido->detalles()
            ->where('cantidad_generada', '>', 0)
            ->exists()
            || PedidoEntrega::query()
                ->whereHas('detalle', fn ($query) => $query->where('pedido_id', $pedido->id))
                ->exists();

        if ($tieneInventario) {
            throw ValidationException::withMessages([
                'cliente' => 'No puedes cambiar el cliente porque el pedido ya tiene inventario generado.',
            ]);
        }
    }

    private function texto(mixed $valor): ?string
    {
        $valor = trim((string) ($valor ?? ''));

        return $valor === '' ? null : $valor;
    }

    private function numeros(mixed $valor): ?string
    {
        $valor = preg_replace('/\D+/', '', (string) ($valor ?? ''));

        return $valor === '' ? null : $valor;
    }

    private function email(mixed $valor): ?string
    {
        $valor = mb_strtolower(trim((string) ($valor ?? '')));

        return $valor === '' ? null : $valor;
    }
}
