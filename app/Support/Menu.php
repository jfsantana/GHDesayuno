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
        $panel = ['texto' => 'Panel', 'ruta' => 'admin.dashboard', 'activo' => 'admin.*', 'icono' => 'panel'];
        $caja = ['texto' => 'Caja', 'ruta' => 'caja.index', 'activo' => 'caja.*', 'icono' => 'caja'];
        $puesto = ['texto' => 'Despacho', 'ruta' => 'puesto.index', 'activo' => 'puesto.*', 'icono' => 'puesto'];

        return match ($usuario->rol) {
            'superadmin' => [$panel, $puesto],
            'admin' => [$panel, $caja, $puesto],
            'caja' => [$caja],
            'puesto' => [$puesto],
        };
    }

    /** Módulos del panel administrativo. */
    public static function administracion(User $usuario): array
    {
        return [
            ['texto' => $usuario->rol === 'superadmin' ? 'Iglesias' : 'Iglesia', 'ruta' => 'admin.empresas.index', 'activo' => 'admin.empresas.*', 'icono' => 'iglesia'],
            ['texto' => 'Eventos', 'ruta' => 'admin.eventos.index', 'activo' => 'admin.eventos.*', 'icono' => 'evento'],
            ['texto' => 'Puestos', 'ruta' => 'admin.puestos.index', 'activo' => 'admin.puestos.*', 'icono' => 'puesto'],
            ['texto' => 'Productos', 'ruta' => 'admin.productos.index', 'activo' => ['admin.productos.*', 'admin.categorias.*'], 'icono' => 'producto'],
            ['texto' => 'Equipo', 'ruta' => 'admin.usuarios.index', 'activo' => 'admin.usuarios.*', 'icono' => 'equipo'],
            ['texto' => 'Tarjetas', 'ruta' => 'admin.tarjetas.index', 'activo' => 'admin.tarjetas.*', 'icono' => 'qr'],
        ];
    }
}
