<?php

namespace App\Support\Envios;

use App\Models\Hotel;
use App\Models\Producto;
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
     * @return array{hotel: string, titular: string, codigo: string, vigencia: string, por_dia: int, adicionales: int, total: int, horario: ?string, mensaje: ?string, url: string, actualizado: bool}
     */
    public static function datos(Tarjeta $tarjeta, ?string $nombre = null, bool $actualizado = false): array
    {
        $hotel = Hotel::actual();
        // Ticket manual con cantidad total (Fase 4.4): se usa cualquier día de la vigencia, no "hasta la salida".
        $total = $tarjeta->esManual() && $tarjeta->modo_cantidad === Tarjeta::TOTAL ? (int) $tarjeta->cantidad : 0;
        // Una sección por tipo de comida del ticket (Fase 4.8), cada una con su horario.
        $comidas = array_map(function (string $tipo) use ($tarjeta, $hotel, $total) {
            $cupo = CupoHabitacion::de($tarjeta, $tipo);

            return [
                'tipo' => $tipo,
                'plural' => mb_convert_case(Producto::nombreTipo($tipo), MB_CASE_TITLE),
                'del' => Producto::delTipo($tipo),
                'por_dia' => $cupo->mayorPorDia(),
                'adicionales' => $total > 0 ? 0 : $cupo->adicionalesTotales(),
                'total' => $total,
                'horario' => $hotel?->textoHorario($tipo),
            ];
        }, CupoHabitacion::tiposDe($tarjeta));
        $primera = $comidas[0];

        return [
            'hotel' => $hotel?->nombre ?? config('app.name'),
            'titular' => self::nombre($nombre ?? $tarjeta->titular()),
            'codigo' => $tarjeta->codigo,
            'vigencia' => 'del '.$tarjeta->valido_desde->format('d/m/Y').' al '.$tarjeta->valido_hasta->format('d/m/Y'),
            'por_dia' => $primera['por_dia'],
            'adicionales' => $primera['adicionales'],
            'total' => $total,
            'horario' => $primera['horario'],
            'comidas' => $comidas,
            'mensaje' => filled($hotel?->mensaje_huesped) ? $hotel->mensaje_huesped : null,
            'url' => $tarjeta->urlConsulta(),
            'actualizado' => $actualizado,
        ];
    }

    /** Aviso de que lo del régimen no se acumula: con un solo tipo, en sus palabras. */
    public static function noSeAcumula(array $datos): string
    {
        $comidas = $datos['comidas'] ?? [];

        return count($comidas) === 1 && $comidas[0]['tipo'] === Producto::DESAYUNO
            ? 'El desayuno incluido no tomado en el día no se acumula.'
            : 'Lo incluido no tomado en su día no se acumula.';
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
