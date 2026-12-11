<?php

namespace App\Console\Commands;

use App\Services\TelegramResumenService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class TelegramResumenDia extends Command
{
    protected $signature = 'telegram:resumen-dia {--fecha= : Fecha AAAA-MM-DD; por defecto hoy}';

    protected $description = 'Envía a Telegram el cierre del día contra la meta del presupuesto';

    public function handle(TelegramResumenService $resumen): int
    {
        $fecha = $this->option('fecha')
            ? Carbon::parse($this->option('fecha'), 'America/Bogota')
            : now('America/Bogota');

        if (! $resumen->enviarDia($fecha)) {
            $this->error('No se pudo enviar el resumen del día a Telegram.');

            return self::FAILURE;
        }

        $this->info('Resumen del día enviado a Telegram.');

        return self::SUCCESS;
    }
}
