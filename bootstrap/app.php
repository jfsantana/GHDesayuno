<?php

use App\Http\Middleware\CabecerasDeSeguridad;
use App\Http\Middleware\UsarDireccionDeLaApp;
use App\Http\Middleware\VerificarRol;
use Dotenv\Dotenv;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Env;
use Symfony\Component\HttpFoundation\Response;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [UsarDireccionDeLaApp::class, CabecerasDeSeguridad::class]);
        // Preferencias del menú que escribe el navegador (no llevan datos personales): sin cifrar para poder leerlas.
        $middleware->encryptCookies(except: ['menu-lateral']);
        $middleware->alias([
            'rol' => VerificarRol::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => route($request->user()->rutaInicio()));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Formulario vencido (error 419): se vuelve al acceso con un aviso en español.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() === 419 && ! $request->expectsJson()) {
                return redirect()->route('login')
                    ->with('aviso', 'La página expiró por inactividad. Inténtalo de nuevo.');
            }

            return $response;
        });
    })->create();

/*
 * En este proyecto el archivo .env tiene prioridad sobre las variables de entorno
 * del sistema operativo (p. ej. DB_URL o DB_DATABASE definidas en Windows para
 * otras aplicaciones). En pruebas no aplica: manda lo definido en phpunit.xml.
 */
$app->afterBootstrapping(LoadEnvironmentVariables::class, function (Application $app): void {
    if (Env::get('APP_ENV') === 'testing' || $app->configurationIsCached()) {
        return;
    }

    Dotenv::createMutable($app->environmentPath(), $app->environmentFile())->safeLoad();
});

return $app;
