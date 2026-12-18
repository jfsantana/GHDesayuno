<?php

namespace App\Support\Entregas;

use App\Models\Hotel;
use App\Models\Tarjeta;
use App\Support\Envios\MensajeTarjeta;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Icg\OcupanteIcg;
use Throwable;

/**
 * Lo que el cajero ve de la habitación (V0.1 R21 y R22, Fase 4.5): reserva, habitación, nombres de los
 * ocupantes y el aviso de carta blanca. Se pide al ICG en cada lectura y no se guarda.
 * Nunca lleva teléfono, correo ni montos. Si el ICG no responde, la entrega sigue igual (S4).
 */
final class InfoHabitacion
{
    public function __construct(private readonly IcgGateway $icg) {}

    /** @return array{reserva: string, habitacion: ?int, ocupantes: list<array{nombre: string, adulto: bool}>, carta_blanca: ?array{limite_usd: ?string}, sin_icg: bool}|null */
    public function de(Tarjeta $tarjeta): ?array
    {
        if ($tarjeta->esManual() || $tarjeta->linea === null || ! $tarjeta->reserva) {
            return null;
        }

        $numero = $tarjeta->reserva->num_reserva;
        $info = ['reserva' => $numero, 'habitacion' => $tarjeta->habitacion, 'ocupantes' => [], 'carta_blanca' => null, 'sin_icg' => false];

        try {
            $info['ocupantes'] = array_values(array_map(
                fn (OcupanteIcg $o) => ['nombre' => self::nombre($o->nombre), 'adulto' => $o->adulto],
                array_filter($this->icg->ocupantes($numero), fn (OcupanteIcg $o) => $o->linea === $tarjeta->linea && filled($o->nombre)),
            ));
            $info['carta_blanca'] = self::cartaBlanca($this->icg->camposLibres($numero), Hotel::actual());
        } catch (IcgNoDisponible|Throwable $e) {
            report($e);
            $info['sin_icg'] = true;
        }

        return $info;
    }

    /**
     * Carta blanca si algún campo libre configurado tiene su valor (sin distinguir mayúsculas).
     *
     * @param  array<string, ?string>  $campos
     * @return array{limite_usd: ?string}|null
     */
    public static function cartaBlanca(array $campos, ?Hotel $hotel): ?array
    {
        if (! $hotel) {
            return null;
        }

        $campos = array_change_key_case($campos, CASE_UPPER);
        $tiene = collect($hotel->camposCartaBlanca())
            ->contains(fn (string $valor, string $campo) => mb_strtoupper(trim((string) ($campos[$campo] ?? ''))) === mb_strtoupper($valor));

        if (! $tiene) {
            return null;
        }

        $limite = $hotel->carta_blanca_limite ? trim((string) ($campos[mb_strtoupper($hotel->carta_blanca_limite)] ?? '')) : '';

        return ['limite_usd' => is_numeric(str_replace(',', '.', $limite)) ? number_format((float) str_replace(',', '.', $limite), 2, '.', '') : null];
    }

    /** "PEREZ, JUAN" (formato del ICG) → "Juan Perez". */
    private static function nombre(?string $nombre): string
    {
        return MensajeTarjeta::nombre($nombre);
    }
}
