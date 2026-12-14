<?php

namespace App\Providers;

use App\Support\Envios\DesvioPruebas;
use App\Support\Marca;
use Illuminate\Support\Facades\View;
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
        DesvioPruebas::aplicarAlCorreo($this->app);

        View::composer(
            ['components.layouts.app', 'components.layouts.guest', 'components.layouts.pos'],
            fn ($view) => $view->with('marca', Marca::actual(request())),
        );
    }
}
