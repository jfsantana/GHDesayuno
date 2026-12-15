<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Solo en desarrollo: si la app se abre por otra dirección (por ejemplo localhost/GHDesayuno/public,
 * que usa el PHP de Wamp sin el controlador del ICG), se redirige a APP_URL, el sitio con PHP 8.3 y sqlsrv.
 */
class UsarDireccionDeLaApp
{
    public function handle(Request $request, Closure $next): Response
    {
        $app = parse_url((string) config('app.url'));

        if (! app()->environment('local') || empty($app['host']) || $request->getHost() === $app['host']) {
            return $next($request);
        }

        $destino = rtrim((string) config('app.url'), '/').'/'.ltrim($request->path(), '/');

        return redirect()->away($request->isMethod('GET') ? $destino.($request->getQueryString() ? '?'.$request->getQueryString() : '') : rtrim((string) config('app.url'), '/'));
    }
}
