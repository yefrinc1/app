<?php

namespace App\Services;

use App\Models\Cliente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClienteUnificacionService
{
    private const TABLAS = [
        'pedidos',
        'ventas',
        'instalacion_evidencias',
        'portal_juego_accesos',
        'portal_codigo_solicitudes',
        'puntos_canjes',
        'puntos_movimientos',
        'puntos_evidencias',
        'puntos_progresos',
    ];
    private const CAMPOS = ['nombre', 'codigo_pais', 'telefono', 'usuario', 'email', 'notas'];

    public function vistaPrevia(int $principalId, int $duplicadoId): array
    {
        [$principal, $duplicado] = $this->clientes($principalId, $duplicadoId);
        return $this->resumen($principal, $duplicado);
    }

    private function clientes(int $principalId, int $duplicadoId, bool $bloquear = false): array
    {
        if ($principalId === $duplicadoId) {
            throw ValidationException::withMessages(['clientes' => 'Selecciona dos clientes distintos.']);
        }

        $query = Cliente::query()->whereIn('id', [$principalId, $duplicadoId])->orderBy('id');
        if ($bloquear) {
            $query->lockForUpdate();
        }
        $clientes = $query->get()->keyBy('id');
        $principal = $clientes->get($principalId);
        $duplicado = $clientes->get($duplicadoId);

        if (!$principal || !$duplicado) {
            throw ValidationException::withMessages(['clientes' => 'Un cliente ya fue archivado o no existe. Vuelve a buscarlo.']);
        }
        if ($principal->user_id && $duplicado->user_id) {
            throw ValidationException::withMessages(['clientes' => 'Ambos clientes tienen cuenta del portal. Debes revisar sus accesos antes de unificarlos.']);
        }

        return [$principal, $duplicado];
    }

    private function conteos(int $id): array
    {
        $conteos = [];
        foreach (self::TABLAS as $tabla) {
            $conteos[$tabla] = $this->consultaRelacionCliente($tabla, $id)->count();
        }
        return $conteos;
    }

    private function consultaRelacionCliente(string $tabla, int $clienteId)
    {
        if (! Schema::hasTable($tabla)) {
            return DB::table('clientes')->whereRaw('0 = 1');
        }

        if ($tabla !== 'ventas') {
            return DB::table($tabla)->where('cliente_id', $clienteId);
        }

        $usuario = Cliente::normalizarUsuario(
            Cliente::query()->whereKey($clienteId)->value('usuario')
        );

        return DB::table('ventas')->where(function ($consulta) use ($clienteId, $usuario) {
            $consulta->where('cliente_id', $clienteId);

            if ($usuario) {
                $consulta->orWhere(function ($texto) use ($usuario) {
                    $texto->whereNull('cliente_id')
                        ->whereRaw(
                            'LOWER(REPLACE(REPLACE(COALESCE(cliente, ""), " ", ""), "@", "")) = ?',
                            [$usuario]
                        );
                });
            }
        });
    }

    private function datos(Cliente $cliente): array
    {
        $datos = $cliente->only(array_merge(['id', 'user_id', 'portal_requiere_verificacion_email'], self::CAMPOS));
        $datos['portal_activo'] = (bool) $cliente->user_id;
        $datos['correo_acceso'] = $cliente->cuentaPortal?->email;
        return $datos;
    }

    private function firma(Cliente $principal, Cliente $duplicado): string
    {
        return hash('sha256', json_encode([
            $principal->getAttributes(), $duplicado->getAttributes(),
            $this->conteos($principal->id), $this->conteos($duplicado->id),
        ], JSON_THROW_ON_ERROR));
    }

    private function resumen(Cliente $principal, Cliente $duplicado): array
    {
        $existentes = $this->conteos($principal->id);
        $transferencias = $this->conteos($duplicado->id);
        $totales = [];
        foreach (self::TABLAS as $tabla) {
            $totales[$tabla] = (int) ($existentes[$tabla] ?? 0) + (int) ($transferencias[$tabla] ?? 0);
        }

        return [
            'principal' => $this->datos($principal),
            'duplicado' => $this->datos($duplicado),
            'existentes' => $existentes,
            'transferencias' => $transferencias,
            'totales' => $totales,
            'firma' => $this->firma($principal, $duplicado),
            'correo_acceso' => ($principal->user_id ? $principal : $duplicado)->cuentaPortal?->email,
        ];
    }

    public function unificar(array $datos, int $operadorId): int
    {
        return DB::transaction(function () use ($datos, $operadorId) {
            [$principal, $duplicado] = $this->clientes(
                (int) $datos['principal_id'], (int) $datos['duplicado_id'], true
            );

            if (!hash_equals($this->firma($principal, $duplicado), $datos['firma'])) {
                throw ValidationException::withMessages(['clientes' => 'Los registros cambiaron. Revisa nuevamente la vista previa.']);
            }

            // Detiene la operación si el proyecto añadió relaciones no cubiertas.
            $referencias = DB::select(
                "SELECT TABLE_NAME AS tabla, COLUMN_NAME AS columna
                 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'clientes'"
            );
            foreach ($referencias as $referencia) {
                if (!in_array($referencia->tabla, self::TABLAS, true) || $referencia->columna !== 'cliente_id') {
                    throw ValidationException::withMessages(['clientes' => 'Existe una relación adicional en '.$referencia->tabla.'. Debe integrarse antes de unificar.']);
                }
            }
            $columnas = DB::select(
                "SELECT TABLE_NAME AS tabla FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'cliente_id'"
            );
            foreach ($columnas as $columna) {
                if (!in_array($columna->tabla, self::TABLAS, true)) {
                    throw ValidationException::withMessages(['clientes' => 'Existe una tabla adicional con cliente_id: '.$columna->tabla.'. Debe integrarse antes de unificar.']);
                }
            }

            $elegidos = [];
            foreach (['nombre', 'usuario', 'email'] as $campo) {
                $origen = $datos['selecciones'][$campo] === 'principal' ? $principal : $duplicado;
                $elegidos[$campo] = $origen->$campo;
            }
            $telefono = $datos['selecciones']['telefono'] === 'principal' ? $principal : $duplicado;
            $elegidos['telefono'] = preg_replace('/\D+/', '', (string) $telefono->telefono) ?: null;
            $elegidos['codigo_pais'] = preg_replace('/\D+/', '', (string) $telefono->codigo_pais) ?: null;
            $elegidos['usuario'] = Cliente::normalizarUsuario($elegidos['usuario']);
            $elegidos['email'] = !empty($elegidos['email']) ? mb_strtolower(trim($elegidos['email']), 'UTF-8') : null;
            $notas = array_filter(array_unique([$principal->notas, $duplicado->notas]));
            $elegidos['notas'] = implode("\n\n", $notas) ?: null;

            $reglas = [];
            foreach (['telefono', 'usuario', 'email'] as $campo) {
                $reglas[$campo] = ['nullable', Rule::unique('clientes', $campo)
                    ->where(fn ($q) => $q->whereNotIn('id', [$principal->id, $duplicado->id])->whereNull('deleted_at'))];
            }
            Validator::make($elegidos, $reglas, [
                'telefono.unique' => 'El teléfono elegido pertenece a un tercer cliente.',
                'usuario.unique' => 'El usuario elegido pertenece a un tercer cliente.',
                'email.unique' => 'El correo elegido pertenece a un tercer cliente.',
            ])->validate();

            $antes = ['principal' => $this->datos($principal), 'duplicado' => $this->datos($duplicado)];
            $transferidas = [];
            foreach (self::TABLAS as $tabla) {
                $transferidas[$tabla] = $tabla === 'puntos_progresos'
                    ? $this->transferirProgresosPuntos($principal->id, $duplicado->id)
                    : $this->consultaRelacionCliente($tabla, $duplicado->id)
                        ->update(['cliente_id' => $principal->id]);
            }

            $userId = $principal->user_id ?: $duplicado->user_id;
            $requiereVerificacion = (bool) ($principal->user_id
                ? $principal->portal_requiere_verificacion_email
                : $duplicado->portal_requiere_verificacion_email);
            $activatedAt = $principal->user_id ? $principal->portal_activated_at : $duplicado->portal_activated_at;

            // Libera los identificadores antes de asignarlos al registro conservado.
            DB::table('clientes')->where('id', $duplicado->id)->update([
                'telefono' => null, 'usuario' => null, 'email' => null, 'user_id' => null,
                'portal_token_hash' => null, 'portal_token_expires_at' => null,
                'portal_activated_at' => null, 'portal_requiere_verificacion_email' => false,
                'deleted_at' => now(), 'updated_at' => now(),
            ]);
            $principal->fill($elegidos);
            $principal->user_id = $userId;
            $principal->portal_requiere_verificacion_email = $requiereVerificacion;
            $principal->portal_activated_at = $activatedAt;
            $principal->portal_token_hash = null;
            $principal->portal_token_expires_at = null;
            $principal->save();

            DB::table('cliente_unificaciones')->insert([
                'principal_id_original' => $principal->id,
                'duplicado_id_original' => $duplicado->id,
                'operador_id_original' => $operadorId,
                'motivo' => $datos['motivo'],
                'antes' => json_encode($antes, JSON_THROW_ON_ERROR),
                'despues' => json_encode($this->datos($principal->fresh()), JSON_THROW_ON_ERROR),
                'transferencias' => json_encode($transferidas, JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return $principal->id;
        }, 3);
    }

    private function transferirProgresosPuntos(int $principalId, int $duplicadoId): int
    {
        if (! Schema::hasTable('puntos_progresos')) {
            return 0;
        }

        $progresos = DB::table('puntos_progresos')
            ->where('cliente_id', $duplicadoId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($progresos as $progreso) {
            $claveOriginal = (string) $progreso->clave_periodo;
            $claveNormalizada = preg_replace_callback(
                '/^(visita|oferta):'.preg_quote((string) $duplicadoId, '/').':/',
                fn (array $coincidencia) => $coincidencia[1].':'.$principalId.':',
                $claveOriginal
            ) ?? $claveOriginal;

            if ($claveNormalizada !== $claveOriginal) {
                $existente = DB::table('puntos_progresos')
                    ->where('clave_periodo', $claveNormalizada)
                    ->lockForUpdate()
                    ->first();

                if ($existente) {
                    // Para una misma misión diaria se conserva un solo progreso.
                    // Si el duplicado ya fue reclamado y el principal no, se
                    // conserva el reclamado; en los demás casos prevalece el del
                    // cliente principal. Los movimientos ya otorgados se mantienen
                    // como historial y pasan al saldo unificado.
                    if ($progreso->estado === 'reclamado' && $existente->estado !== 'reclamado') {
                        DB::table('puntos_progresos')->where('id', $existente->id)->delete();
                    } else {
                        DB::table('puntos_progresos')->where('id', $progreso->id)->delete();
                        continue;
                    }
                }
            }

            DB::table('puntos_progresos')->where('id', $progreso->id)->update([
                'cliente_id' => $principalId,
                'clave_periodo' => $claveNormalizada,
                'updated_at' => now(),
            ]);
        }

        return $progresos->count();
    }
}
