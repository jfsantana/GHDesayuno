<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uso: ->middleware(['auth', 'rol:recepcionista'])
 * admin_all (soporte) entra a las pantallas de todos los roles.
 */
class VerificarRol
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->user();

        // Cubre a quien fue desactivado (o a cuyo restaurante desactivaron) con la sesión abierta.
        if (! $usuario->puedeIngresar()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort_if($request->expectsJson(), 403, 'Tu cuenta está desactivada.');

            return redirect()->route('login')
                ->with('aviso', 'Tu cuenta está desactivada. Avisa al administrador.');
        }

        abort_unless(
            $usuario->rol === User::ADMIN_ALL || in_array($usuario->rol, $roles, true),
            403,
            'No tienes permiso para entrar a esta sección.',
        );

        $respuesta = $next($request);

        // En equipos compartidos, el botón "atrás" no debe mostrar pantallas tras cerrar sesión.
        $respuesta->headers->set('Cache-Control', 'no-store, private');

        return $respuesta;
    }
}
