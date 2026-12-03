<?php

namespace App\Http\Requests;

use App\Models\Cliente;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreVentaManualRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('ventas.crear') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('cliente_nuevo')) {
            return;
        }

        $cliente = $this->input('cliente_nuevo', []);
        $cliente['codigo_pais'] = filled($cliente['codigo_pais'] ?? null) ? preg_replace('/\D/', '', $cliente['codigo_pais']) : null;
        $cliente['telefono'] = filled($cliente['telefono'] ?? null) ? preg_replace('/\D/', '', $cliente['telefono']) : null;
        $cliente['usuario'] = Cliente::normalizarUsuario($cliente['usuario'] ?? null);
        $cliente['email'] = filled($cliente['email'] ?? null) ? strtolower(trim($cliente['email'])) : null;
        $this->merge(['cliente_nuevo' => $cliente]);
    }

    public function rules(): array
    {
        return [
            'cliente_id' => ['nullable', 'integer', 'exists:clientes,id', 'required_without:cliente_nuevo'],
            'cliente_nuevo' => ['nullable', 'array', 'required_without:cliente_id'],
            'cliente_nuevo.nombre' => ['nullable', 'string', 'max:120'],
            'cliente_nuevo.codigo_pais' => ['nullable', 'string', 'max:5'],
            'cliente_nuevo.telefono' => ['nullable', 'string', 'max:20'],
            'cliente_nuevo.usuario' => ['nullable', 'string', 'max:100'],
            'cliente_nuevo.email' => ['nullable', 'email', 'max:150'],
            'cliente_nuevo.notas' => ['nullable', 'string', 'max:2000'],
            'juego' => ['required', 'string', 'max:255'],
            'tipo_cuenta' => ['required', Rule::in(['Primaria', 'Secundaria'])],
            'consola' => ['required', Rule::in(['PS4', 'PS5'])],
            'precio' => ['required', 'numeric', 'min:0'],
            'moneda' => ['required', Rule::in(['COP', 'USD'])],
            'medio_pago' => ['required', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'cliente_id.required_without' => 'Selecciona un cliente o registra uno nuevo.',
            'cliente_nuevo.required_without' => 'Selecciona un cliente o registra uno nuevo.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->filled('cliente_id') || ! $this->has('cliente_nuevo')) {
                return;
            }

            $nuevo = $this->input('cliente_nuevo', []);
            $tieneIdentidad = collect(['nombre', 'telefono', 'usuario', 'email'])
                ->contains(fn ($campo) => filled($nuevo[$campo] ?? null));

            if (! $tieneIdentidad) {
                $validator->errors()->add('cliente_nuevo.nombre', 'Ingresa al menos nombre, teléfono, Instagram o correo del nuevo cliente.');
            }
        });
    }
}
