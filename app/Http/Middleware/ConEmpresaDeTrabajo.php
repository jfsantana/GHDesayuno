<?php

namespace App\Http\Middleware;

use App\Support\EmpresaDeTrabajo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deja en la petición la empresa sobre la que se va a operar.
 * Los controladores y las validaciones solo consultan datos a través de ella.
 */
class ConEmpresaDeTrabajo
{
    public function handle(Request $request, Closure $next): Response
    {
        $empresa = EmpresaDeTrabajo::para($request);

        if (! $empresa) {
            return redirect()->route('admin.empresas.index')
                ->with('aviso', 'Elige primero la iglesia que vas a administrar.');
        }

        $request->attributes->set('empresa', $empresa);

        return $next($request);
    }
}
