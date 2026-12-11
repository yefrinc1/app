<?php

namespace App\Console\Commands;

use App\Services\TelegramNotifier;
use Illuminate\Console\Command;

class TelegramProbar extends Command
{
    protected $signature = 'telegram:probar';

    protected $description = 'Envía un mensaje de prueba al chat de Telegram configurado';

    public function handle(TelegramNotifier $telegram): int
    {
        $ok = $telegram->enviar(implode("\n", [
            '🤖 Bot de Mrjuegoz conectado.',
            'Comandos: /hoy  /mes  /pendientes',
        ]));

        if (! $ok) {
            $this->error('No se pudo enviar. Revisa TELEGRAM_BOT_TOKEN, TELEGRAM_CHAT_ID y que hayas escrito /start al bot.');

            return self::FAILURE;
        }

        $this->info('Mensaje de prueba enviado a Telegram.');

        return self::SUCCESS;
    }
}
