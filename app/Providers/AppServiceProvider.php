<?php

namespace App\Providers;

use App\Models\CostoRestaurante;
use App\Models\Hotel;
use App\Models\Producto;
use App\Models\Restaurante;
use App\Models\TipoComida;
use App\Models\User;
use App\Support\Auditoria\AuditarAcceso;
use App\Support\Auditoria\AuditarModelo;
use App\Support\Auditoria\AuditarUsuario;
use App\Support\Envios\CanalWhatsapp;
use App\Support\Envios\DesvioPruebas;
use App\Support\Envios\WhatsappCloudApi;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgSqlServer;
use App\Support\Marca;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(IcgGateway::class, IcgSqlServer::class);
        $this->app->bind(CanalWhatsapp::class, WhatsappCloudApi::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        DesvioPruebas::aplicarAlCorreo($this->app);

        Event::listen(Login::class, [AuditarAcceso::class, 'entrada']);
        Event::listen(Logout::class, [AuditarAcceso::class, 'salida']);
        Event::listen(Failed::class, [AuditarAcceso::class, 'fallo']);
        Event::listen(Lockout::class, [AuditarAcceso::class, 'bloqueo']);
        User::observe(AuditarUsuario::class);

        foreach ([Hotel::class, Restaurante::class, Producto::class, CostoRestaurante::class, TipoComida::class] as $modelo) {
            $modelo::observe(AuditarModelo::class);
        }

        View::composer(
            ['components.layouts.app', 'components.layouts.guest', 'components.layouts.pos'],
            fn ($view) => $view->with('marca', Marca::actual(request())),
        );
    }
}
