<?php

namespace App\Observers;

use App\Models\CorreoJuego;
use App\Models\Notificaciones;
use App\Services\TelegramNotifier;

class NotificacionesObserver
{
    public function __construct(private TelegramNotifier $telegram)
    {
    }

    public function created(Notificaciones $notificacion): void
    {
        $lineas = ['🔔 <b>Nueva notificación</b>'];

        if (filled($notificacion->tipo)) {
            $lineas[] = 'Tipo: '.$this->e((string) $notificacion->tipo);
        }
        if (filled($notificacion->juego)) {
            $lineas[] = 'Juego: '.$this->e((string) $notificacion->juego);
        }

        if ($notificacion->id_correo_juego) {
            $correo = CorreoJuego::query()->find($notificacion->id_correo_juego)?->correo;
            if ($correo) {
                $lineas[] = 'Cuenta: '.$this->e($correo);
            }
        }

        if (filled($notificacion->mensaje)) {
            $lineas[] = $this->e((string) $notificacion->mensaje);
        }

        $this->telegram->enviar(implode("\n", $lineas));
    }

    private function e(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
