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
                ['texto' => 'Indicadores', 'ruta' => 'gerente.indicadores', 'activo' => 'gerente.indicadores*', 'icono' => 'panel'],
            ],
            User::ADMIN_FINANCIERO => [
                ['texto' => 'Indicadores', 'ruta' => 'financiero.indicadores', 'activo' => 'financiero.indicadores*', 'icono' => 'panel'],
            ],
            User::RECEPCIONISTA => [
                ['texto' => 'Emitir tarjeta', 'ruta' => 'recepcion.emitir', 'activo' => 'recepcion.emitir*', 'icono' => 'qr'],
                ['texto' => 'Buscar tarjeta', 'ruta' => 'recepcion.tarjetas.index', 'activo' => 'recepcion.tarjetas.*', 'icono' => 'buscar'],
            ],
            User::CAJERO_RESTAURANTE => [
                ['texto' => 'Escáner', 'ruta' => 'caja.escaner', 'activo' => 'caja.escaner', 'icono' => 'qr'],
            ],
            User::ADMIN_RESTAURANTE => [
                ['texto' => 'Tablero', 'ruta' => 'restaurante.tablero', 'activo' => 'restaurante.tablero*', 'icono' => 'panel'],
                ['texto' => 'Contingencia', 'ruta' => 'restaurante.contingencia.index', 'activo' => 'restaurante.contingencia.*', 'icono' => 'evento'],
            ],
        };
    }

    /** Pestañas de la administración del hotel (SPEC §2). */
    public static function administracion(): array
    {
        return [
            ['texto' => 'Indicadores', 'ruta' => 'admin.indicadores', 'activo' => 'admin.indicadores*', 'icono' => 'panel'],
            ['texto' => 'Hotel', 'ruta' => 'admin.hotel.edit', 'activo' => 'admin.hotel.*', 'icono' => 'hotel'],
            ['texto' => 'Periodos', 'ruta' => 'admin.periodos.index', 'activo' => 'admin.periodos.*', 'icono' => 'evento'],
            ['texto' => 'Restaurantes', 'ruta' => 'admin.restaurantes.index', 'activo' => 'admin.restaurantes.*', 'icono' => 'puesto'],
            ['texto' => 'Comidas', 'ruta' => 'admin.comidas.index', 'activo' => 'admin.comidas.*', 'icono' => 'producto'],
            ['texto' => 'Usuarios', 'ruta' => 'admin.usuarios.index', 'activo' => 'admin.usuarios.*', 'icono' => 'equipo'],
            ['texto' => 'Desayunos por habitación', 'ruta' => 'admin.desayunos.index', 'activo' => 'admin.desayunos.*', 'icono' => 'hotel'],
            ['texto' => 'Tarjetas', 'ruta' => 'admin.tarjetas.index', 'activo' => 'admin.tarjetas.*', 'icono' => 'buscar'],
            ['texto' => 'Anulaciones', 'ruta' => 'admin.anulaciones.index', 'activo' => 'admin.anulaciones.*', 'icono' => 'alerta'],
            ['texto' => 'Contingencia', 'ruta' => 'admin.contingencia.index', 'activo' => 'admin.contingencia.*', 'icono' => 'ok'],
            ['texto' => 'Auditoría', 'ruta' => 'admin.auditoria.index', 'activo' => 'admin.auditoria.*', 'icono' => 'buscar'],
        ];
    }
}
