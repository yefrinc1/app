<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\User;
use App\Notifications\VerificarCorreoPortal;
use App\Services\VincularVentasAntiguasService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class PortalActivacionController extends Controller
{
    public function __construct(private VincularVentasAntiguasService $vinculador)
    {
    }

    public function show(string $token): Response|RedirectResponse
    {
        $cliente = $this->clienteValido($token);

        return Inertia::render('PortalCliente/Activar', [
            'token' => $token,
            'cliente' => [
                'nombre' => $cliente->nombre,
                'codigo_pais' => $cliente->codigo_pais ?: '57',
                'telefono' => $cliente->telefono,
                'usuario' => $this->normalizarUsuario($cliente->usuario),
                'email' => $cliente->email,
                'contacto' => $this->contactoProtegido($cliente),
                'telefono_bloqueado' => $this->normalizarNumero($cliente->telefono) !== '',
                'usuario_bloqueado' => $this->normalizarUsuario($cliente->usuario) !== '',
            ],
            'expiresAt' => $cliente->portal_token_expires_at?->toIso8601String(),
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $clienteInicial = $this->clienteValido($token);

        $request->merge([
            'name' => trim((string) $request->input('name')),
            'codigo_pais' => preg_replace('/\D/', '', (string) $request->input('codigo_pais')),
            'telefono' => preg_replace('/\D/', '', (string) $request->input('telefono')),
            'usuario' => $this->normalizarUsuario($request->input('usuario')),
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $datos = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'codigo_pais' => ['required', 'digits_between:1,5'],
            'telefono' => [
                'required', 'digits_between:7,15',
                Rule::unique('clientes', 'telefono')->ignore($clienteInicial->id),
            ],
            'usuario' => [
                'required', 'string', 'max:255', 'regex:/^[a-z0-9._]+$/i',
                Rule::unique('clientes', 'usuario')->ignore($clienteInicial->id),
            ],
            'email' => [
                'required', 'string', 'lowercase', 'email', 'max:255',
                Rule::unique('users', 'email'),
                Rule::unique('clientes', 'email')->ignore($clienteInicial->id),
            ],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $datos = $this->conservarDatosRegistrados($clienteInicial, $datos);

        $user = DB::transaction(function () use ($clienteInicial, $datos, $token) {
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($clienteInicial->id);

            if ($cliente->user_id || ! hash_equals((string) $cliente->portal_token_hash, hash('sha256', $token))
                || ! $cliente->portal_token_expires_at || $cliente->portal_token_expires_at->isPast()) {
                throw ValidationException::withMessages([
                    'token' => 'Este enlace ya fue utilizado o venció. Solicita uno nuevo a MRJUEGOZ.',
                ]);
            }

            // Se comprueba nuevamente con la fila bloqueada para impedir que una
            // petición simultánea reemplace datos que ya estaban registrados.
            $datos = $this->conservarDatosRegistrados($cliente, $datos);

            $user = User::create([
                'name' => $datos['name'],
                'email' => strtolower($datos['email']),
                'password' => Hash::make($datos['password']),
            ]);
            $user->forceFill(['email_verified_at' => null])->save();

            Role::firstOrCreate(['name' => 'cliente', 'guard_name' => 'web']);
            $user->assignRole('cliente');

            $cliente->forceFill([
                'nombre' => $datos['name'],
                'codigo_pais' => $datos['codigo_pais'],
                'telefono' => $datos['telefono'],
                'usuario' => $datos['usuario'],
                'email' => $datos['email'],
                'user_id' => $user->id,
                'portal_token_hash' => null,
                'portal_token_expires_at' => null,
                'portal_activated_at' => now(),
                'portal_requiere_verificacion_email' => true,
            ])->save();

            $this->vinculador->vincularCliente($cliente);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('portal_mostrar_oferta', true);

        try {
            // Los correos se envían después de confirmar la transacción.
            event(new Registered($user));
            $user->notify(new VerificarCorreoPortal);
        } catch (\Throwable $error) {
            report($error);
            return redirect()->route('portal.correo.notice')->with(
                'portal_correo_error',
                'Tu cuenta fue creada, pero no pudimos enviar el correo. Puedes reenviarlo desde esta pantalla.'
            );
        }

        return redirect()->route('portal.correo.notice')->with('portal_correo_enviado', true);
    }

    private function clienteValido(string $token): Cliente
    {
        $cliente = Cliente::query()->where('portal_token_hash', hash('sha256', $token))->first();

        if ($cliente && ! $cliente->user_id && $cliente->portal_token_expires_at?->isFuture()) {
            return $cliente;
        }

        throw new HttpResponseException(
            redirect()->route('login')->with(
                'status',
                'Si ya activaste tu cuenta, inicia sesión con tu correo y contraseña.'
            )
        );
    }

    private function contactoProtegido(Cliente $cliente): string
    {
        if ($cliente->telefono) {
            return 'Teléfono terminado en '.substr($cliente->telefono, -4);
        }

        $usuario = $this->normalizarUsuario($cliente->usuario);
        if ($usuario !== '') {
            return '@'.mb_substr($usuario, 0, 2, 'UTF-8').'***';
        }

        return 'Ficha de cliente #'.$cliente->id;
    }

    private function normalizarUsuario(?string $usuario): string
    {
        return Cliente::normalizarUsuario($usuario) ?? '';
    }

    private function normalizarNumero(mixed $valor): string
    {
        return preg_replace('/\D/', '', (string) ($valor ?? '')) ?? '';
    }

    private function conservarDatosRegistrados(Cliente $cliente, array $datos): array
    {
        $errores = [];
        $telefono = $this->normalizarNumero($cliente->telefono);

        if ($telefono !== '') {
            $codigoPais = $this->normalizarNumero($cliente->codigo_pais) ?: '57';

            if ($datos['telefono'] !== $telefono || $datos['codigo_pais'] !== $codigoPais) {
                $errores['telefono'] = 'El teléfono ya está registrado y no se puede cambiar desde este enlace.';
            }

            $datos['telefono'] = $telefono;
            $datos['codigo_pais'] = $codigoPais;
        }

        $usuario = $this->normalizarUsuario($cliente->usuario);

        if ($usuario !== '') {
            if ($datos['usuario'] !== $usuario) {
                $errores['usuario'] = 'El usuario de Instagram ya está registrado y no se puede cambiar desde este enlace.';
            }

            $datos['usuario'] = $usuario;
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

        return $datos;
    }
}
