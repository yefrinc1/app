<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramNotifier
{
    public function enviar(string $texto): bool
    {
        $token = (string) config('telegram.bot_token');
        $chatId = (string) config('telegram.chat_id');

        if (! config('telegram.enabled') || $token === '' || $chatId === '') {
            return false;
        }

        try {
            $respuesta = Http::timeout(8)->asForm()->post(
                "https://api.telegram.org/bot{$token}/sendMessage",
                [
                    'chat_id' => $chatId,
                    'text' => $texto,
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => true,
                ]
            );

            if (! $respuesta->successful()) {
                Log::warning('Telegram rechazó el mensaje.', [
                    'status' => $respuesta->status(),
                    'body' => $respuesta->body(),
                ]);

                return false;
            }

            return true;
        } catch (\Throwable $excepcion) {
            Log::warning('No se pudo enviar el mensaje a Telegram: '.$excepcion->getMessage());

            return false;
        }
    }
}
