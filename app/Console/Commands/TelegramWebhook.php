<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class TelegramWebhook extends Command
{
    protected $signature = 'telegram:webhook
                            {--eliminar : Quita el webhook en Telegram}
                            {--url= : URL HTTPS del webhook. Por defecto APP_URL/api/webhooks/telegram}';

    protected $description = 'Registra o elimina el webhook de comandos de Telegram';

    public function handle(): int
    {
        $token = (string) config('telegram.bot_token');
        $secret = (string) config('telegram.webhook_secret');

        if ($token === '' || $secret === '') {
            $this->error('Faltan TELEGRAM_BOT_TOKEN o TELEGRAM_WEBHOOK_SECRET en el .env.');

            return self::FAILURE;
        }

        if ($this->option('eliminar')) {
            $respuesta = Http::timeout(15)->asForm()->post(
                "https://api.telegram.org/bot{$token}/deleteWebhook",
                ['drop_pending_updates' => true]
            );

            if (! $respuesta->successful() || ! ($respuesta->json('ok') ?? false)) {
                $this->error('No se pudo eliminar el webhook: '.$respuesta->body());

                return self::FAILURE;
            }

            $this->info('Webhook de Telegram eliminado.');

            return self::SUCCESS;
        }

        $url = (string) ($this->option('url') ?: rtrim((string) config('app.url'), '/').'/api/webhooks/telegram');

        if (! str_starts_with($url, 'https://')) {
            $this->error('Telegram exige HTTPS. Corre este comando en Hostinger (APP_URL debe ser https).');

            return self::FAILURE;
        }

        $respuesta = Http::timeout(15)->asForm()->post(
            "https://api.telegram.org/bot{$token}/setWebhook",
            [
                'url' => $url,
                'secret_token' => $secret,
                'allowed_updates' => json_encode(['message']),
                'drop_pending_updates' => true,
            ]
        );

        if (! $respuesta->successful() || ! ($respuesta->json('ok') ?? false)) {
            $this->error('No se pudo registrar el webhook: '.$respuesta->body());

            return self::FAILURE;
        }

        $this->info('Webhook registrado: '.$url);
        $this->info('Desde Telegram escribe /hoy, /mes o /pendientes.');

        return self::SUCCESS;
    }
}
