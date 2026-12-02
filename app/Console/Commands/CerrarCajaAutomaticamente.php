<?php

namespace App\Console\Commands;

use App\Services\CierreCajaAutomaticoService;
use Illuminate\Console\Command;

class CerrarCajaAutomaticamente extends Command
{
    protected $signature = 'caja:cerrar-automaticamente
                            {--fecha= : Fecha específica en formato AAAA-MM-DD; por defecto se cierra ayer}';

    protected $description = 'Crea de forma idempotente el cierre de caja de la fecha indicada o del día anterior';

    public function handle(CierreCajaAutomaticoService $service): int
    {
        $resultado = $service->ejecutar($this->option('fecha'));
        $cierre = $resultado['cierre'];

        if (! $resultado['creado']) {
            $this->info("Ya existe el cierre de caja para {$cierre->fecha}.");

            return self::SUCCESS;
        }

        $this->info("Cierre de caja creado para {$cierre->fecha} con saldo final {$cierre->saldo_final}.");

        return self::SUCCESS;
    }
}
