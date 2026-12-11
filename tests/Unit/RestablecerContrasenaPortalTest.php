<?php

namespace Tests\Unit;

use App\Models\User;
use App\Notifications\RestablecerContrasenaPortal;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\MailManager;
use Tests\TestCase;

class RestablecerContrasenaPortalTest extends TestCase
{
    public function test_utiliza_el_diseno_gamer_y_conserva_el_token_de_restablecimiento(): void
    {
        $usuario = new User([
            'name' => 'Jugador de prueba',
            'email' => 'jugador@example.com',
        ]);
        $usuario->id = 456;
        $notificacion = new RestablecerContrasenaPortal('token-seguro');

        $this->assertInstanceOf(ResetPassword::class, $notificacion);

        $correo = $notificacion->toMail($usuario);

        $this->assertSame('🔐 Recupera tu acceso gamer · MRJUEGOZ', $correo->subject);
        $this->assertSame('emails.portal.restablecer-contrasena', $correo->view['html']);
        $this->assertStringContainsString('/reset-password/token-seguro', $correo->viewData['urlRestablecimiento']);
        $this->assertStringContainsString('email=jugador%40example.com', $correo->viewData['urlRestablecimiento']);

        config([
            'mail.default' => 'array',
            'mail.brand_logo_url' => 'https://app.mrjuegozadmin.com/images/logo-rojo-mrjuegoz.png',
        ]);
        app(MailManager::class)->forgetMailers();
        $usuario->notify($notificacion);

        $mensaje = app(MailManager::class)
            ->mailer('array')
            ->getSymfonyTransport()
            ->messages()
            ->last()
            ->getOriginalMessage();

        $this->assertStringContainsString(
            'https://app.mrjuegozadmin.com/images/logo-rojo-mrjuegoz.png',
            $mensaje->getHtmlBody()
        );
        $this->assertCount(0, $mensaje->getAttachments());
    }
}
