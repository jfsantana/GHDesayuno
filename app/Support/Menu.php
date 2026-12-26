<?php

namespace App\Support;

use App\Models\Contingencia;
use App\Models\Tarjeta;
use App\Models\User;

/**
 * Navegación que ve cada rol, agrupada por tarea. Es solo presentación:
 * el acceso real lo controla el middleware `rol` en routes/web.php.
 *
 * - Hasta MAXIMO_BARRA destinos: barra simple (arriba en computador, abajo en celular).
 * - Más de MAXIMO_BARRA: menú lateral con grupos y, en celular, barra inferior con los destinos
 *   marcados `barra` más "Más", que abre el resto.
 * - `aviso` es la clave de un contador de pendientes (ver avisos()).
 */
final class Menu
{
    /** Destinos que caben en una barra simple. */
    public const MAXIMO_BARRA = 4;

    /**
     * @return list<array{titulo: ?string, items: list<array{texto: string, ruta: string, activo: string, icono: string, barra?: bool, aviso?: string}>}>
     */
    public static function grupos(User $usuario): array
    {
        return match ($usuario->rol) {
            User::ADMIN_ALL, User::ADMIN_HOTEL => [
                ['titulo' => 'Inicio', 'items' => [
                    ['texto' => 'Panel', 'ruta' => 'admin.panel', 'activo' => 'admin.panel', 'icono' => 'inicio'],
                    ['texto' => 'Indicadores', 'ruta' => 'admin.indicadores', 'activo' => 'admin.indicadores*', 'icono' => 'panel', 'barra' => true],
                ]],
                ['titulo' => 'Operación diaria', 'items' => [
                    ['texto' => 'Tickets', 'ruta' => 'admin.tarjetas.index', 'activo' => 'admin.tarjetas.*', 'icono' => 'buscar', 'barra' => true],
                    ['texto' => 'Anulaciones', 'ruta' => 'admin.anulaciones.index', 'activo' => 'admin.anulaciones.*', 'icono' => 'alerta', 'barra' => true, 'aviso' => 'anulaciones'],
                    ['texto' => 'Contingencia', 'ruta' => 'admin.contingencia.index', 'activo' => 'admin.contingencia.*', 'icono' => 'lista', 'aviso' => 'contingencia'],
                    ['texto' => 'Desayunos por habitación', 'ruta' => 'admin.desayunos.index', 'activo' => 'admin.desayunos.*', 'icono' => 'cama'],
                ]],
                ['titulo' => 'Configuración', 'items' => [
                    ['texto' => 'Hotel', 'ruta' => 'admin.hotel.edit', 'activo' => 'admin.hotel.*', 'icono' => 'hotel'],
                    ['texto' => 'Restaurantes', 'ruta' => 'admin.restaurantes.index', 'activo' => 'admin.restaurantes.*', 'icono' => 'puesto'],
                    ['texto' => 'Tipos de comida', 'ruta' => 'admin.tipos-comida.index', 'activo' => 'admin.tipos-comida.*', 'icono' => 'tipos'],
                    ['texto' => 'Comidas', 'ruta' => 'admin.comidas.index', 'activo' => 'admin.comidas.*', 'icono' => 'producto'],
                    ['texto' => 'Usuarios', 'ruta' => 'admin.usuarios.index', 'activo' => 'admin.usuarios.*', 'icono' => 'equipo'],
                    ['texto' => 'Periodos', 'ruta' => 'admin.periodos.index', 'activo' => 'admin.periodos.*', 'icono' => 'evento'],
                ]],
                ['titulo' => 'Control', 'items' => [
                    ['texto' => 'Auditoría', 'ruta' => 'admin.auditoria.index', 'activo' => 'admin.auditoria.*', 'icono' => 'auditoria'],
                ]],
            ],
            User::GERENTE_HOTEL => [
                ['titulo' => 'Inicio', 'items' => [
                    ['texto' => 'Indicadores', 'ruta' => 'gerente.indicadores', 'activo' => 'gerente.indicadores*', 'icono' => 'panel', 'barra' => true],
                    ['texto' => 'Proyección de comidas', 'ruta' => 'gerente.proyeccion', 'activo' => 'gerente.proyeccion', 'icono' => 'lista'],
                ]],
                ['titulo' => 'Tickets manuales', 'items' => [
                    ['texto' => 'Tickets manuales', 'ruta' => 'gerente.manuales.index', 'activo' => 'gerente.manuales.*', 'icono' => 'qr', 'barra' => true],
                    ['texto' => 'Beneficiarios', 'ruta' => 'gerente.beneficiarios.index', 'activo' => 'gerente.beneficiarios.*', 'icono' => 'equipo'],
                ]],
                ['titulo' => 'Aprobaciones', 'items' => [
                    ['texto' => 'Anulaciones', 'ruta' => 'gerente.anulaciones.index', 'activo' => 'gerente.anulaciones.*', 'icono' => 'alerta', 'barra' => true, 'aviso' => 'anulaciones'],
                ]],
                ['titulo' => 'Pagos', 'items' => [
                    ['texto' => 'Cierres de pago', 'ruta' => 'gerente.cierres.index', 'activo' => 'gerente.cierres.*', 'icono' => 'dinero'],
                ]],
            ],
            User::ADMIN_FINANCIERO => [
                ['titulo' => null, 'items' => [
                    ['texto' => 'Indicadores', 'ruta' => 'financiero.indicadores', 'activo' => 'financiero.indicadores*', 'icono' => 'panel'],
                    ['texto' => 'Cierre de pago', 'ruta' => 'financiero.cierres.index', 'activo' => 'financiero.cierres.*', 'icono' => 'dinero'],
                    ['texto' => 'Ajustes', 'ruta' => 'financiero.ajustes.index', 'activo' => 'financiero.ajustes.*', 'icono' => 'ajustes'],
                ]],
            ],
            User::RECEPCIONISTA => [
                ['titulo' => null, 'items' => [
                    ['texto' => 'Buscar ticket', 'ruta' => 'recepcion.tarjetas.index', 'activo' => 'recepcion.tarjetas.*', 'icono' => 'buscar'],
                    ['texto' => 'Tickets manuales', 'ruta' => 'recepcion.manuales.index', 'activo' => 'recepcion.manuales.*', 'icono' => 'qr'],
                    ['texto' => 'Beneficiarios', 'ruta' => 'recepcion.beneficiarios.index', 'activo' => 'recepcion.beneficiarios.*', 'icono' => 'equipo'],
                ]],
            ],
            User::CAJERO_RESTAURANTE => [
                ['titulo' => null, 'items' => [
                    ['texto' => 'Escáner', 'ruta' => 'caja.escaner', 'activo' => 'caja.escaner', 'icono' => 'qr'],
                ]],
            ],
            User::ADMIN_RESTAURANTE => [
                ['titulo' => null, 'items' => [
                    ['texto' => 'Tablero', 'ruta' => 'restaurante.tablero', 'activo' => 'restaurante.tablero*', 'icono' => 'panel'],
                    ['texto' => 'Contingencia', 'ruta' => 'restaurante.contingencia.index', 'activo' => 'restaurante.contingencia.*', 'icono' => 'lista'],
                    ['texto' => 'Correcciones', 'ruta' => 'restaurante.correcciones.index', 'activo' => 'restaurante.correcciones.*', 'icono' => 'editar'],
                    ['texto' => 'Cierres pagados', 'ruta' => 'restaurante.cierres.index', 'activo' => 'restaurante.cierres.*', 'icono' => 'dinero'],
                ]],
            ],
        };
    }

    /** Todos los destinos, sin los grupos. */
    public static function items(User $usuario): array
    {
        return collect(self::grupos($usuario))->flatMap(fn (array $grupo) => $grupo['items'])->all();
    }

    /** ¿Lleva menú lateral (más destinos de los que caben en una barra simple)? */
    public static function lateral(User $usuario): bool
    {
        return count(self::items($usuario)) > self::MAXIMO_BARRA;
    }

    /**
     * Pendientes por atender, por clave de aviso. Solo cuenta lo que ese rol puede resolver:
     * el administrador, anulaciones de tickets de habitación y entregas de contingencia; el gerente,
     * anulaciones de tickets manuales.
     *
     * @return array<string, int>
     */
    public static function avisos(User $usuario): array
    {
        return match ($usuario->rol) {
            User::ADMIN_ALL, User::ADMIN_HOTEL => [
                'anulaciones' => Tarjeta::where('estado', Tarjeta::ANULACION_SOLICITADA)->whereNotIn('tipo', Tarjeta::TIPOS_MANUALES)->count(),
                'contingencia' => Contingencia::where('estado', Contingencia::PENDIENTE)->count(),
            ],
            User::GERENTE_HOTEL => [
                'anulaciones' => Tarjeta::where('estado', Tarjeta::ANULACION_SOLICITADA)->whereIn('tipo', Tarjeta::TIPOS_MANUALES)->count(),
            ],
            default => [],
        };
    }
}
