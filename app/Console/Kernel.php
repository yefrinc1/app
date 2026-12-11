<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('queue:work --queue=default --stop-when-empty --tries=5 --timeout=120')
            ->everyMinute()
            ->withoutOverlapping(5);

        $schedule->command('caja:cerrar-automaticamente')
            ->dailyAt('00:05')
            ->timezone('America/Bogota')
            ->withoutOverlapping(30);

        $schedule->command('portal:sincronizar-ofertas')
            ->dailyAt('02:15')
            ->timezone('America/Bogota')
            ->withoutOverlapping(30);

        $schedule->command('telegram:resumen-dia')
            ->dailyAt('23:00')
            ->timezone('America/Bogota')
            ->withoutOverlapping(30);

        $schedule->command('telegram:resumen-mes')
            ->lastDayOfMonth('23:05')
            ->timezone('America/Bogota')
            ->withoutOverlapping(30);

        if (config('telegram.polling')) {
            $schedule->command('telegram:comandos')
                ->everyMinute()
                ->withoutOverlapping(1);
        }
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
