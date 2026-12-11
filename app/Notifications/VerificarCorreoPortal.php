<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class VerificarCorreoPortal extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutosVigencia = 60;
        $url = URL::temporarySignedRoute(
            'portal.correo.verificar',
            now()->addMinutes($minutosVigencia),
            ['id' => $notifiable->getKey(), 'hash' => sha1($notifiable->email)]
        );

        return (new MailMessage)
            ->subject('🎮 Activa tu portal gamer · MRJUEGOZ')
            ->view([
                'html' => 'emails.portal.verificar-correo',
                'text' => 'emails.portal.verificar-correo-texto',
            ], [
                'nombre' => $notifiable->name,
                'urlVerificacion' => $url,
                'minutosVigencia' => $minutosVigencia,
            ]);
    }
}
