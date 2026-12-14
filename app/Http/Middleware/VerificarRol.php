<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uso: ->middleware(['auth', 'rol:caja,admin'])
 */
class VerificarRol
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->user();

        // Cubre a quien fue desactivado mientras tenía la sesión abierta.
        if (! $usuario->puedeIngresar()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort_if($request->expectsJson(), 403, 'Tu cuenta está desactivada.');

            return redirect()->route('login')
                ->with('aviso', 'Tu cuenta está desactivada. Avisa al administrador.');
        }

        if (! in_array($usuario->rol, $roles, true)) {
            abort_if($request->expectsJson(), 403, 'No tienes permiso para realizar esta acción.');

            return redirect()->route($usuario->rutaInicio())
                ->with('aviso', 'No tienes permiso para entrar a esa sección. Te trajimos a tu pantalla principal.');
        }

        $respuesta = $next($request);

        // En equipos compartidos, el botón "atrás" no debe mostrar pantallas tras cerrar sesión.
        $respuesta->headers->set('Cache-Control', 'no-store, private');

        return $respuesta;
    }
}
