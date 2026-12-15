<?php

namespace App\Support;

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
