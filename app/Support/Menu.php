<?php

namespace App\Support;

use App\Models\User;

/**
 * Opciones de navegación que ve cada rol. Es solo presentación:
 * el acceso real lo controla el middleware `rol` en routes/web.php.
 * Las opciones de cada rol se agregan en las fases 1.2 y siguientes.
 */
final class Menu
{
    /** @return list<array{texto: string, ruta: string, activo: string, icono: string}> */
    public static function para(User $usuario): array
    {
        return [
            ['texto' => 'Inicio', 'ruta' => 'inicio.panel', 'activo' => 'inicio.*', 'icono' => 'panel'],
        ];
    }
}
