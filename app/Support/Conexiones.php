<?php

namespace App\Support;

use App\Support\Icg\IcgSqlServer;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Estado de las conexiones para la pantalla Hotel. Nunca devuelve credenciales,
 * servidores ni mensajes de error crudos (pueden incluirlos).
 */
final class Conexiones
{
    /** @return array<string, array{nombre: string, configurada: bool, detalle: string}> */
    public static function estado(): array
    {
        $correo = config('mail.default');
        $correoListo = ! in_array($correo, ['log', 'array', null], true);

        return [
            'icg' => [
                'nombre' => 'ICG (reservas)',
                'configurada' => filled(config('database.connections.icg.host')),
                'detalle' => filled(config('database.connections.icg.host')) ? 'Configurada. Usa "Probar" para verificar.' : 'Sin configurar.',
            ],
            'correo' => [
                'nombre' => 'Correo',
                'configurada' => $correoListo,
                'detalle' => $correoListo ? 'Configurado.' : 'Sin configurar: los correos solo quedan en el registro.',
            ],
            'whatsapp' => [
                'nombre' => 'WhatsApp',
                'configurada' => filled(config('services.whatsapp.url')) && filled(config('services.whatsapp.token')),
                'detalle' => filled(config('services.whatsapp.token')) ? 'Configurado.' : 'Sin configurar: falta el proveedor.',
            ],
        ];
    }

    /**
     * Prueba real contra el ICG y revisa que estén sus procedimientos.
     * La cuenta de la aplicación solo ve en sys.procedures los que puede ejecutar,
     * así que uno sin instalar o sin permiso sale como faltante.
     *
     * @return array{ok: bool, mensaje: string, faltan: list<string>}
     */
    public static function diagnosticoIcg(): array
    {
        if (! self::probarIcg()) {
            return ['ok' => false, 'mensaje' => 'El ICG no responde. Avisa a soporte.', 'faltan' => []];
        }

        try {
            $vistos = array_map(fn ($f) => strtolower($f->name), DB::connection('icg')->select("SELECT name FROM sys.procedures WHERE name LIKE 'sp[_]gh[_]%'"));
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'mensaje' => 'El ICG responde, pero no se pudo revisar sus procedimientos. Avisa a soporte.', 'faltan' => []];
        } finally {
            DB::purge('icg');
        }

        $faltan = array_values(array_filter(IcgSqlServer::PROCEDIMIENTOS, fn ($p) => ! in_array($p, $vistos, true)));

        return $faltan === []
            ? ['ok' => true, 'mensaje' => 'El ICG responde y tiene sus '.count(IcgSqlServer::PROCEDIMIENTOS).' procedimientos.', 'faltan' => []]
            : ['ok' => false, 'mensaje' => 'El ICG responde, pero falta instalar o dar permiso a: '.implode(', ', $faltan).'. Avisa a soporte: hay que correr database/icg/01_procedimientos.sql y 02_firma.sql.', 'faltan' => $faltan];
    }

    /** Prueba real contra el ICG. Devuelve true o false, sin detalles del error. */
    public static function probarIcg(): bool
    {
        if (blank(config('database.connections.icg.host'))) {
            return false;
        }

        try {
            return (int) DB::connection('icg')->selectOne('SELECT 1 AS ok')->ok === 1;
        } catch (Throwable $e) {
            report($e);

            return false;
        } finally {
            DB::purge('icg');
        }
    }
}
