<?php

namespace App\Support\Envios;

use App\Models\Hotel;
use App\Models\Tarjeta;
use Carbon\CarbonImmutable;

/**
 * Datos del mensaje al huésped (SPEC §4). Nunca lleva el número de reserva, el teléfono ni el correo.
 */
final class MensajeTarjeta
{
    /**
     * @return array{hotel: string, titular: string, codigo: string, vigencia: string, por_dia: int, horario: ?string, mensaje: ?string, url: string}
     */
    public static function datos(Tarjeta $tarjeta): array
    {
        $hotel = Hotel::actual();

        return [
            'hotel' => $hotel?->nombre ?? config('app.name'),
            'titular' => self::nombre($tarjeta->reserva?->nombre_titular),
            'codigo' => $tarjeta->codigo,
            'vigencia' => 'del '.$tarjeta->valido_desde->format('d/m/Y').' al '.$tarjeta->valido_hasta->format('d/m/Y'),
            'por_dia' => self::porDia($tarjeta),
            'horario' => $hotel?->horarioDesayuno(),
            'mensaje' => filled($hotel?->mensaje_huesped) ? $hotel->mensaje_huesped : null,
            'url' => $tarjeta->urlConsulta(),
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

    /** Desayunos por día según la última foto de la reserva (el mayor de la vigencia). */
    private static function porDia(Tarjeta $tarjeta): int
    {
        $reserva = $tarjeta->reserva?->comoReservaIcg();

        if ($reserva === null) {
            return 0;
        }

        $mayor = 0;
        $hasta = CarbonImmutable::parse($tarjeta->valido_hasta);

        for ($dia = CarbonImmutable::parse($tarjeta->valido_desde); $dia->lte($hasta); $dia = $dia->addDay()) {
            $mayor = max($mayor, $reserva->personasConDerecho($dia));
        }

        return $mayor;
    }
}
