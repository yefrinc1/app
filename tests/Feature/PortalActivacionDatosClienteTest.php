<?php

namespace Tests\Feature;

use App\Models\Cliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PortalActivacionDatosClienteTest extends TestCase
{
    use RefreshDatabase;

    public function test_muestra_como_bloqueados_los_datos_que_ya_estan_registrados(): void
    {
        [$cliente, $token] = $this->crearClienteConToken([
            'telefono' => '3001234567',
            'usuario' => '@cliente.existente',
        ]);

        $this->get(route('portal.activar.show', $token))
            ->assertOk()
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->component('PortalCliente/Activar')
                ->where('cliente.telefono_bloqueado', true)
                ->where('cliente.usuario_bloqueado', true)
                ->where('cliente.telefono', $cliente->telefono)
                ->where('cliente.usuario', 'cliente.existente'));
    }

    public function test_no_permite_cambiar_telefono_ni_instagram_ya_registrados(): void
    {
        [$cliente, $token] = $this->crearClienteConToken([
            'telefono' => '3001234567',
            'usuario' => 'cliente.existente',
        ]);

        $respuesta = $this->from(route('portal.activar.show', $token))
            ->post(route('portal.activar.store', $token), $this->datosActivacion([
                'telefono' => '3119998877',
                'usuario' => 'usuario.cambiado',
            ]));

        $respuesta->assertRedirect(route('portal.activar.show', $token))
            ->assertSessionHasErrors(['telefono', 'usuario']);

        $cliente->refresh();
        $this->assertSame('3001234567', $cliente->telefono);
        $this->assertSame('cliente.existente', $cliente->usuario);
        $this->assertNull($cliente->user_id);
    }

    public function test_permite_completar_telefono_e_instagram_si_estaban_vacios(): void
    {
        Notification::fake();
        [$cliente, $token] = $this->crearClienteConToken();

        $respuesta = $this->post(
            route('portal.activar.store', $token),
            $this->datosActivacion()
        );

        $respuesta->assertRedirect(route('portal.correo.notice'));

        $cliente->refresh();
        $this->assertSame('3007654321', $cliente->telefono);
        $this->assertSame('cliente.nuevo', $cliente->usuario);
        $this->assertNotNull($cliente->user_id);
    }

    public function test_bloquea_cada_dato_por_separado_y_permite_completar_el_vacio(): void
    {
        Notification::fake();
        [$cliente, $token] = $this->crearClienteConToken([
            'telefono' => '3001234567',
            'usuario' => null,
        ]);

        $this->get(route('portal.activar.show', $token))
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->where('cliente.telefono_bloqueado', true)
                ->where('cliente.usuario_bloqueado', false));

        $respuesta = $this->post(route('portal.activar.store', $token), $this->datosActivacion([
            'telefono' => '3001234567',
            'usuario' => 'instagram.completado',
        ]));

        $respuesta->assertRedirect(route('portal.correo.notice'));

        $cliente->refresh();
        $this->assertSame('3001234567', $cliente->telefono);
        $this->assertSame('instagram.completado', $cliente->usuario);
    }

    private function crearClienteConToken(array $atributos = []): array
    {
        $token = Str::random(64);
        $cliente = Cliente::create(array_merge([
            'nombre' => 'Cliente de prueba',
            'codigo_pais' => '57',
            'email' => null,
        ], $atributos));

        $cliente->forceFill([
            'portal_token_hash' => hash('sha256', $token),
            'portal_token_expires_at' => now()->addDay(),
        ])->save();

        return [$cliente, $token];
    }

    private function datosActivacion(array $cambios = []): array
    {
        return array_merge([
            'name' => 'Cliente de prueba',
            'codigo_pais' => '57',
            'telefono' => '3007654321',
            'usuario' => 'cliente.nuevo',
            'email' => 'cliente.portal@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ], $cambios);
    }
}
