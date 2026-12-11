<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResultadoEvidenciaGarantia extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public bool $aprobada,
        public string $juego,
        public string $tipoCuenta,
        public string $consola,
        public ?string $motivoRechazo,
        public string $urlJuego,
        public ?string $imagenJuego = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->aprobada
                ? "✅ Garantía activada · Tu juego ya está protegido · {$this->juego} · MRJUEGOZ"
                : "❌ Garantía rechazada · Envía una nueva evidencia · {$this->juego} · MRJUEGOZ")
            ->view([
                'html' => 'emails.portal.resultado-evidencia-garantia',
                'text' => 'emails.portal.resultado-evidencia-garantia-texto',
            ], [
                'nombre' => $notifiable->name,
                'aprobada' => $this->aprobada,
                'juego' => $this->juego,
                'imagenJuego' => $this->imagenJuego,
                'tipoCuenta' => $this->tipoCuenta,
                'consola' => $this->consola,
                'motivoRechazo' => $this->motivoRechazo,
                'urlJuego' => $this->urlJuego,
            ]);
    }
}
