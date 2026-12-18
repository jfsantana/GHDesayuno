<?php

namespace App\Support\Icg;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** El ICG no respondió. El mensaje es para recepción; el detalle técnico queda en el registro. */
class IcgNoDisponible extends RuntimeException
{
    public const MENSAJE = 'No hay conexión con el sistema de reservas (ICG). Intenta de nuevo en unos minutos; si sigue igual, avisa a soporte.';

    public static function por(?Throwable $causa = null): self
    {
        if ($incompleto = self::incompleto($causa)) {
            Log::error('ICG incompleto: '.get_class($causa).': '.$causa->getMessage());

            return $incompleto;
        }

        // El detalle técnico (sin datos del huésped) queda en el registro para soporte.
        Log::warning('ICG no disponible: '.($causa ? get_class($causa).': '.$causa->getMessage() : 'falta configurar la conexión icg'));

        return new self(self::MENSAJE, 0, $causa);
    }

    /**
     * SQL Server 2812: no existe el procedimiento. 229: falta el permiso EXECUTE
     * (por ejemplo, se reinstaló 01_procedimientos.sql sin volver a correr 02_firma.sql).
     */
    private static function incompleto(?Throwable $causa): ?IcgIncompleto
    {
        if (! $causa) {
            return null;
        }

        $codigo = $causa instanceof QueryException || $causa instanceof \PDOException ? ($causa->errorInfo[1] ?? null) : null;
        $texto = $causa->getMessage();
        preg_match('/(sp_gh_\w+)/i', $texto, $m);
        $proc = $m[1] ?? 'de la aplicación';

        if ($codigo === 2812 || preg_match('/Could not find stored procedure|No se encontró el procedimiento almacenado/i', $texto)) {
            return new IcgIncompleto("El ICG responde, pero falta instalar el procedimiento {$proc} en la base puente. Avisa a soporte: hay que correr database/icg/01_procedimientos.sql y 02_firma.sql.", $proc, $causa);
        }

        if ($codigo === 229 || preg_match('/EXECUTE permission was denied|Se denegó el permiso EXECUTE/i', $texto)) {
            return new IcgIncompleto("El ICG responde, pero la aplicación no tiene permiso sobre el procedimiento {$proc}. Avisa a soporte: hay que correr database/icg/02_firma.sql.", $proc, $causa);
        }

        return null;
    }
}
