<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReiniciarMrPuntos extends Command
{
    protected $signature = 'mr-puntos:reiniciar {--force : Ejecutar sin solicitar confirmación}';

    protected $description = 'Deja en cero los saldos y elimina toda la actividad de MR Puntos';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm(
            'Se eliminarán movimientos, reclamos pendientes, evidencias de misiones y canjes de MR Puntos. ¿Continuar?'
        )) {
            $this->components->info('No se realizaron cambios.');
            return self::SUCCESS;
        }

        $eliminados = DB::transaction(function () {
            $conteos = [
                'movimientos'=>DB::table('puntos_movimientos')->count(),
                'progresos'=>DB::table('puntos_progresos')->count(),
                'evidencias'=>DB::table('puntos_evidencias')->count(),
                'canjes'=>DB::table('puntos_canjes')->count(),
            ];

            DB::table('puntos_movimientos')->delete();
            DB::table('puntos_progresos')->delete();
            DB::table('puntos_evidencias')->delete();
            DB::table('puntos_canjes')->delete();

            return $conteos;
        });

        $this->components->info('MR Puntos fue reiniciado correctamente. Todos los clientes quedaron con 0 puntos.');
        $this->table(['Registro', 'Eliminados'], collect($eliminados)->map(fn ($total, $tabla) => [$tabla, $total])->values()->all());

        return self::SUCCESS;
    }
}
