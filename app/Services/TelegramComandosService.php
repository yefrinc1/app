<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class TelegramComandosService
{
    public function __construct(
        private TelegramNotifier $telegram,
        private TelegramResumenService $resumen,
        private TelegramPendientesService $pendientes,
    ) {
    }

    /**
     * @param  array<string, mixed>  $update
     */
    public function procesar(array $update): void
    {
        $mensaje = is_array($update['message'] ?? null) ? $update['message'] : null;
        if ($mensaje === null) {
            return;
        }

        $chatId = (string) ($mensaje['chat']['id'] ?? '');
        $texto = trim((string) ($mensaje['text'] ?? ''));
        if ($chatId === '' || $texto === '') {
            return;
        }

        if ($chatId !== (string) config('telegram.chat_id')) {
            Log::info('Telegram ignoró un chat no autorizado.', ['chat_id' => $chatId]);

            return;
        }

        $comando = $this->comando($texto);
        $respuesta = match ($comando) {
            '/hoy' => $this->resumen->textoDia(null, false),
            '/mes' => $this->resumen->textoMes(),
            '/pendientes' => $this->pendientes->texto(),
            '/start', '/help', '/ayuda' => $this->ayuda(),
            default => str_starts_with($comando, '/') ? $this->ayuda() : null,
        };

        if ($respuesta) {
            $this->telegram->enviar($respuesta);
        }
    }

    private function comando(string $texto): string
    {
        $token = strtolower(explode(' ', $texto, 2)[0]);
        $sinBot = explode('@', $token, 2)[0];

        return $sinBot;
    }

    private function ayuda(): string
    {
        return implode("\n", [
            '<b>🤖 Comandos Mrjuegoz</b>',
            '',
            '/hoy — ventas e ingresos de hoy vs meta',
            '/mes — resumen del mes vs presupuesto',
            '/pendientes — lo que está esperando acción',
        ]);
    }
}
