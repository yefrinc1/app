<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class RestablecerContrasenaPortal extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $minutosVigencia = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject('🔐 Recupera tu acceso gamer · MRJUEGOZ')
            ->view([
                'html' => 'emails.portal.restablecer-contrasena',
                'text' => 'emails.portal.restablecer-contrasena-texto',
            ], [
                'nombre' => $notifiable->name,
                'urlRestablecimiento' => $this->resetUrl($notifiable),
                'minutosVigencia' => $minutosVigencia,
            ]);
    }
}
