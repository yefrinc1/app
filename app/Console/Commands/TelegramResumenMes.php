<?php

namespace App\Console\Commands;

use App\Services\TelegramResumenService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class TelegramResumenMes extends Command
{
    protected $signature = 'telegram:resumen-mes {--fecha= : Cualquier día del mes AAAA-MM-DD; por defecto el mes actual}';

    protected $description = 'Envía a Telegram el resumen del mes contra la meta del presupuesto';

    public function handle(TelegramResumenService $resumen): int
    {
        $fecha = $this->option('fecha')
            ? Carbon::parse($this->option('fecha'), 'America/Bogota')
            : now('America/Bogota');

        if (! $resumen->enviarMes($fecha)) {
            $this->error('No se pudo enviar el resumen del mes a Telegram.');

            return self::FAILURE;
        }

        $this->info('Resumen del mes enviado a Telegram.');

        return self::SUCCESS;
    }
}
