<?php

namespace App\Providers;

use App\Models\Notificaciones;
use App\Observers\NotificacionesObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Notificaciones::observe(NotificacionesObserver::class);
    }
}
