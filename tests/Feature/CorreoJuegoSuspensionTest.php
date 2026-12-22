<?php

namespace Tests\Feature;

use App\Models\CorreoGlobales;
use App\Models\CorreoJuego;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CorreoJuegoSuspensionTest extends TestCase
{
    use RefreshDatabase;

    public function test_suspender_deja_la_cuenta_no_disponible_y_reactivar_restaura_el_cupo(): void
    {
        $usuario = $this->usuarioCorreos();
        $cuenta = $this->cuenta('FC 27');

        $this->actingAs($usuario)
            ->from(route('correo-juegos.index'))
            ->patch(route('correo-juegos.suspension', $cuenta), ['suspendido' => true])
            ->assertRedirect(route('correo-juegos.index'));

        $cuenta->refresh();
        $this->assertTrue($cuenta->suspendido);
        $this->assertFalse($cuenta->disponible);

        $this->actingAs($usuario)
            ->from(route('correo-juegos.index'))
            ->patch(route('correo-juegos.suspension', $cuenta), ['suspendido' => false])
            ->assertRedirect(route('correo-juegos.index'));

        $cuenta->refresh();
        $this->assertFalse($cuenta->suspendido);
        $this->assertTrue($cuenta->disponible);
    }

    public function test_una_cuenta_suspendida_no_aparece_en_inventario_disponible(): void
    {
        $usuario = $this->usuarioCorreos();
        $usuario->givePermissionTo(Permission::findOrCreate('inventario.consultar', 'web'));
        $cuenta = $this->cuenta('GTA V');

        $this->actingAs($usuario)
            ->patch(route('correo-juegos.suspension', $cuenta), ['suspendido' => true]);

        $this->actingAs($usuario)
            ->get(route('consultar-inventario', [
                'search' => 'GTA V',
                'alcance' => 'disponibles',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->component('CorreoJuego/Inventario')
                ->where('correos.total', 0)
            );

        $this->actingAs($usuario)
            ->get(route('consultar-inventario', [
                'search' => 'GTA V',
                'alcance' => 'todas',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->component('CorreoJuego/Inventario')
                ->where('correos.total', 1)
                ->where('correos.data.0.suspendido', true)
                ->where('correos.data.0.disponible', false)
            );
    }

    private function usuarioCorreos(): User
    {
        $usuario = User::factory()->create();
        $usuario->givePermissionTo(Permission::findOrCreate('correos.juegos', 'web'));

        return $usuario;
    }

    private function cuenta(string $juego): CorreoJuego
    {
        $global = CorreoGlobales::create([
            'correo' => 'suspendido-'.strtolower(str_replace(' ', '-', $juego)).'@example.com',
            'disponible' => 0,
        ]);

        return CorreoJuego::create([
            'id_correo_globales' => $global->id,
            'juego' => $juego,
            'correo' => $global->correo,
            'contrasena' => 'clave-segura',
            'fecha_nacimiento' => '2001-01-01',
            'primaria_ps4' => 0,
            'primaria_ps5' => 0,
            'secundaria' => 0,
            'disponible' => 1,
        ]);
    }
}
