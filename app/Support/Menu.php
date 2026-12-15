<?php

namespace App\Support;

use App\Models\User;

/**
 * Opciones de navegación que ve cada rol. Es solo presentación:
 * el acceso real lo controla el middleware `rol` en routes/web.php.
 */
final class Menu
{
    /** @return list<array{texto: string, ruta: string, activo: string, icono: string}> */
    public static function para(User $usuario): array
    {
        return match ($usuario->rol) {
            User::ADMIN_ALL, User::ADMIN_HOTEL => [
                ['texto' => 'Panel', 'ruta' => 'admin.panel', 'activo' => 'admin.*', 'icono' => 'panel'],
            ],
            User::GERENTE_HOTEL => [
                ['texto' => 'Indicadores', 'ruta' => 'gerente.indicadores', 'activo' => 'gerente.indicadores', 'icono' => 'panel'],
            ],
            User::RECEPCIONISTA => [
                ['texto' => 'Vender', 'ruta' => 'recepcion.vender', 'activo' => 'recepcion.vender', 'icono' => 'caja'],
            ],
            User::CAJERO_RESTAURANTE => [
                ['texto' => 'Escáner', 'ruta' => 'caja.escaner', 'activo' => 'caja.escaner', 'icono' => 'qr'],
            ],
            User::ADMIN_RESTAURANTE => [
                ['texto' => 'Tablero', 'ruta' => 'restaurante.tablero', 'activo' => 'restaurante.tablero', 'icono' => 'panel'],
            ],
        };
    }

    /** Pestañas de la administración del hotel (SPEC §2). Indicadores llega en la 3.3. */
    public static function administracion(): array
    {
        return [
            ['texto' => 'Hotel', 'ruta' => 'admin.hotel.edit', 'activo' => 'admin.hotel.*', 'icono' => 'iglesia'],
            ['texto' => 'Periodos', 'ruta' => 'admin.periodos.index', 'activo' => 'admin.periodos.*', 'icono' => 'evento'],
            ['texto' => 'Restaurantes', 'ruta' => 'admin.restaurantes.index', 'activo' => 'admin.restaurantes.*', 'icono' => 'puesto'],
            ['texto' => 'Comidas', 'ruta' => 'admin.comidas.index', 'activo' => 'admin.comidas.*', 'icono' => 'producto'],
            ['texto' => 'Usuarios', 'ruta' => 'admin.usuarios.index', 'activo' => 'admin.usuarios.*', 'icono' => 'equipo'],
        ];
    }
}
