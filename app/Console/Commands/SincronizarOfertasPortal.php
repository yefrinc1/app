<?php

namespace App\Console\Commands;

use App\Services\PortalOfertasJumpsellerService;
use Illuminate\Console\Command;
use Throwable;

class SincronizarOfertasPortal extends Command
{
    protected $signature = 'portal:sincronizar-ofertas';

    protected $description = 'Guarda localmente las ofertas de Jumpseller que se muestran en el portal de clientes';

    public function handle(PortalOfertasJumpsellerService $ofertas): int
    {
        try {
            $resultado = $ofertas->sincronizar();
            $this->info("Ofertas del portal actualizadas: {$resultado['productos']} productos y {$resultado['ofertas']} variantes.");

            return self::SUCCESS;
        } catch (Throwable $error) {
            report($error);
            $this->error('No se pudieron actualizar las ofertas. Se conservaron los últimos datos válidos.');

            return self::FAILURE;
        }
    }
}
