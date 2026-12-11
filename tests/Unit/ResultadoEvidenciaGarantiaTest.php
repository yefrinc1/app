<?php

namespace Tests\Unit;

use App\Models\User;
use App\Notifications\ResultadoEvidenciaGarantia;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ResultadoEvidenciaGarantiaTest extends TestCase
{
    public function test_genera_correo_de_garantia_aprobada_con_logo_publico(): void
    {
        $notificacion = $this->notificacion(true);
        $correo = $notificacion->toMail($this->usuario());

        $this->assertInstanceOf(ShouldQueue::class, $notificacion);
        $this->assertSame(
            '✅ Garantía activada · Tu juego ya está protegido · Juego de prueba · MRJUEGOZ',
            $correo->subject
        );
        $this->assertTrue($correo->viewData['aprobada']);
        $this->assertSame('https://cdn.example.com/juego.jpg', $correo->viewData['imagenJuego']);

        $this->renderizarYValidarLogoPublico($notificacion);
    }

    public function test_genera_correo_de_rechazo_con_motivo_y_enlace_para_reintentar(): void
    {
        $correo = $this->notificacion(false)->toMail($this->usuario());

        $this->assertSame(
            '❌ Garantía rechazada · Envía una nueva evidencia · Juego de prueba · MRJUEGOZ',
            $correo->subject
        );
        $this->assertFalse($correo->viewData['aprobada']);
        $this->assertSame('La imagen no muestra la cuenta activada.', $correo->viewData['motivoRechazo']);
        $this->assertSame('https://app.mrjuegozadmin.com/mi-cuenta/juegos/pedido/10', $correo->viewData['urlJuego']);
    }

    private function notificacion(bool $aprobada): ResultadoEvidenciaGarantia
    {
        return new ResultadoEvidenciaGarantia(
            aprobada: $aprobada,
            juego: 'Juego de prueba',
            tipoCuenta: 'Primaria',
            consola: 'PS5',
            motivoRechazo: $aprobada ? null : 'La imagen no muestra la cuenta activada.',
            urlJuego: 'https://app.mrjuegozadmin.com/mi-cuenta/juegos/pedido/10',
            imagenJuego: 'https://cdn.example.com/juego.jpg',
        );
    }

    private function usuario(): User
    {
        $usuario = new User(['name' => 'Jugador', 'email' => 'jugador@example.com']);
        $usuario->id = 10;

        return $usuario;
    }

    private function renderizarYValidarLogoPublico(ResultadoEvidenciaGarantia $notificacion): void
    {
        config([
            'mail.default' => 'array',
            'mail.brand_logo_url' => 'https://app.mrjuegozadmin.com/images/logo-rojo-mrjuegoz.png',
        ]);
        app(MailManager::class)->forgetMailers();
        Notification::sendNow($this->usuario(), $notificacion);

        $mensaje = app(MailManager::class)->mailer('array')->getSymfonyTransport()
            ->messages()->last()->getOriginalMessage();

        $this->assertStringContainsString(
            'https://app.mrjuegozadmin.com/images/logo-rojo-mrjuegoz.png',
            $mensaje->getHtmlBody()
        );
        $this->assertStringContainsString('https://cdn.example.com/juego.jpg', $mensaje->getHtmlBody());
        $this->assertCount(0, $mensaje->getAttachments());
    }
}
