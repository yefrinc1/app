<?php

namespace App\Console\Commands;

use App\Services\TelegramComandosService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class TelegramComandos extends Command
{
    protected $signature = 'telegram:comandos
                            {--escuchar : Queda escuchando (útil en Laragon, Ctrl+C para salir)}';

    protected $description = 'Lee comandos de Telegram con getUpdates (polling). No usar si el webhook está activo.';

    public function handle(TelegramComandosService $comandos): int
    {
        $token = (string) config('telegram.bot_token');
        if ($token === '' || ! config('telegram.enabled')) {
            $this->error('Telegram no está configurado.');

            return self::FAILURE;
        }

        do {
            $offset = (int) Cache::get('telegram:update_offset', 0);
            $parametros = [
                'timeout' => $this->option('escuchar') ? 25 : 0,
                'allowed_updates' => json_encode(['message']),
            ];
            if ($offset > 0) {
                $parametros['offset'] = $offset;
            }

            $respuesta = Http::timeout(40)->get(
                "https://api.telegram.org/bot{$token}/getUpdates",
                $parametros
            );

            if ($respuesta->status() === 409) {
                $this->warn('Telegram tiene un webhook activo. En Hostinger los comandos llegan por webhook; aquí no hace falta polling.');

                return self::SUCCESS;
            }

            if (! $respuesta->successful() || ! ($respuesta->json('ok') ?? false)) {
                $this->error('No se pudieron leer actualizaciones: '.$respuesta->body());

                return self::FAILURE;
            }

            $siguiente = $offset;
            foreach ($respuesta->json('result') ?? [] as $update) {
                if (! is_array($update)) {
                    continue;
                }

                $comandos->procesar($update);
                $siguiente = max($siguiente, ((int) ($update['update_id'] ?? 0)) + 1);
            }

            if ($siguiente > $offset) {
                Cache::forever('telegram:update_offset', $siguiente);
            }
        } while ($this->option('escuchar'));

        return self::SUCCESS;
    }
}
