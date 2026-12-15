<?php

namespace App\Support\Auditoria;

use App\Models\Auditoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Único punto de escritura de la auditoría (solo inserciones).
 * Nunca guarda claves, tokens ni el contacto completo del huésped.
 */
final class Auditor
{
    /** Campos que nunca llegan a la auditoría. */
    private const OCULTOS = ['password', 'remember_token', 'token_qr'];

    public static function registrar(
        string $accion,
        string|Model $entidad,
        ?int $entidadId = null,
        ?array $antes = null,
        ?array $despues = null,
        ?int $usuarioId = null,
    ): Auditoria {
        if ($entidad instanceof Model) {
            $entidadId ??= $entidad->getKey();
            $entidad = $entidad->getTable();
        }

        return Auditoria::create([
            'momento' => now(),
            'usuario_id' => $usuarioId ?? auth()->id(),
            'accion' => $accion,
            'entidad' => $entidad,
            'entidad_id' => $entidadId,
            'antes' => self::limpiar($antes),
            'despues' => self::limpiar($despues),
            'ip' => request()?->ip(),
        ]);
    }

    private static function limpiar(?array $datos): ?array
    {
        if ($datos === null) {
            return null;
        }

        $limpios = Arr::except($datos, self::OCULTOS);

        // Solo se deja constancia de que la clave cambió, nunca su valor.
        if (array_key_exists('password', $datos)) {
            $limpios['clave'] = 'cambiada';
        }

        return $limpios === [] ? null : $limpios;
    }
}
