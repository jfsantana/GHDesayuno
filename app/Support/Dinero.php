<?php

namespace App\Support;

/**
 * Importes en centavos enteros para evitar errores de redondeo.
 * La caja (resources/js/caja.js) usa las mismas fórmulas.
 */
final class Dinero
{
    public static function centavos(string|int|float $monto): int
    {
        return (int) round((float) $monto * 100);
    }

    public static function decimal(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }

    /** Equivalente en céntimos de bolívar de un monto en centavos de dólar. */
    public static function aBolivares(int $centavos, string|float $tasa): int
    {
        return intdiv($centavos * self::centavos($tasa) + 50, 100);
    }

    public static function dolares(int $centavos): string
    {
        return '$ '.number_format($centavos / 100, 2, ',', '.');
    }

    public static function bolivares(int $centavos): string
    {
        return 'Bs. '.number_format($centavos / 100, 2, ',', '.');
    }
}
