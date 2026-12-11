<?php

namespace Tests\Unit;

use App\Models\User;
use App\Notifications\VerificarCorreoPortal;
use Illuminate\Mail\MailManager;
use Tests\TestCase;

class VerificarCorreoPortalTest extends TestCase
{
    public function test_utiliza_la_plantilla_gamer_con_un_enlace_firmado(): void
    {
        $usuario = new User([
            'name' => 'Jugador de prueba',
            'email' => 'jugador@example.com',
        ]);
        $usuario->id = 123;

        $correo = (new VerificarCorreoPortal)->toMail($usuario);

        $this->assertSame('🎮 Activa tu portal gamer · MRJUEGOZ', $correo->subject);
        $this->assertSame([
            'html' => 'emails.portal.verificar-correo',
            'text' => 'emails.portal.verificar-correo-texto',
        ], $correo->view);
        $this->assertSame('Jugador de prueba', $correo->viewData['nombre']);
        $this->assertTrue(
            app('url')->hasValidSignature(
                request()->create($correo->viewData['urlVerificacion'])
            )
        );

        config([
            'mail.default' => 'array',
            'mail.brand_logo_url' => 'https://app.mrjuegozadmin.com/images/logo-rojo-mrjuegoz.png',
        ]);
        app(MailManager::class)->forgetMailers();
        $usuario->notify(new VerificarCorreoPortal);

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
