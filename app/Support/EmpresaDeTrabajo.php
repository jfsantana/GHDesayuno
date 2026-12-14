<?php

namespace App\Support;

use App\Models\Empresa;
use Illuminate\Http\Request;

/**
 * Empresa sobre la que opera el panel administrativo. Es la base del aislamiento:
 * el admin queda fijo en la suya y solo el superadmin puede elegir otra.
 */
final class EmpresaDeTrabajo
{
    private const SESION = 'empresa_de_trabajo';

    public static function para(Request $request): ?Empresa
    {
        $usuario = $request->user();

        if (! $usuario) {
            return null;
        }

        if ($usuario->rol !== 'superadmin') {
            return $usuario->empresa;
        }

        $elegida = $request->hasSession() ? $request->session()->get(self::SESION) : null;

        if ($elegida && $empresa = Empresa::find($elegida)) {
            return $empresa;
        }

        // Si solo existe una, no hace falta elegir.
        $empresas = Empresa::query()->limit(2)->get();

        return $empresas->count() === 1 ? $empresas->first() : null;
    }

    public static function elegir(Request $request, Empresa $empresa): void
    {
        $request->session()->put(self::SESION, $empresa->id);
    }
}
