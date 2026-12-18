<?php

namespace App\Support\Envios;

use App\Models\Hotel;
use App\Models\Tarjeta;
use App\Support\Tarjetas\CupoHabitacion;

/**
 * Datos del mensaje al huésped (SPEC §4). Nunca lleva el número de reserva, el teléfono ni el correo.
 */
final class MensajeTarjeta
{
    /**
     * @param  ?string  $nombre  Nombre del ocupante al que va (V0.1 R12); sin él, el titular de la reserva.
     * @param  bool  $actualizado  Reenvío porque cambiaron sus desayunos (V0.1 R9).
     * @return array{hotel: string, titular: string, codigo: string, vigencia: string, por_dia: int, adicionales: int, horario: ?string, mensaje: ?string, url: string, actualizado: bool}
     */
    public static function datos(Tarjeta $tarjeta, ?string $nombre = null, bool $actualizado = false): array
    {
        $hotel = Hotel::actual();
        $cupo = CupoHabitacion::de($tarjeta);

        return [
            'hotel' => $hotel?->nombre ?? config('app.name'),
            'titular' => self::nombre($nombre ?? $tarjeta->reserva?->nombre_titular),
            'codigo' => $tarjeta->codigo,
            'vigencia' => 'del '.$tarjeta->valido_desde->format('d/m/Y').' al '.$tarjeta->valido_hasta->format('d/m/Y'),
            'por_dia' => $cupo->mayorPorDia(),
            'adicionales' => $cupo->adicionalesTotales(),
            'horario' => $hotel?->horarioDesayuno(),
            'mensaje' => filled($hotel?->mensaje_huesped) ? $hotel->mensaje_huesped : null,
            'url' => $tarjeta->urlConsulta(),
            'actualizado' => $actualizado,
        ];
    }

    /** "PEREZ, JUAN" (formato del ICG) → "Juan Perez". */
    public static function nombre(?string $titular): string
    {
        $titular = trim((string) $titular);

        if ($titular === '') {
            return 'huésped';
        }

        if (str_contains($titular, ',')) {
            [$apellidos, $nombres] = array_map('trim', explode(',', $titular, 2));
            $titular = trim($nombres.' '.$apellidos);
        }

        return mb_convert_case(mb_strtolower($titular), MB_CASE_TITLE);
    }
}
