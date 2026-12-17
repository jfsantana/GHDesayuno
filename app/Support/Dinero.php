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

    /** Suma montos en texto ("12.50") sin errores de redondeo; devuelve "0.00" si no hay nada. */
    public static function sumar(string|int|float|null ...$montos): string
    {
        return self::decimal(array_sum(array_map(fn ($m) => self::centavos($m ?? 0), $montos)));
    }

    /** 1234.5 → "1.234,50" (reportes y tableros, solo USD). */
    public static function formato(string|int|float|null $monto): string
    {
        return number_format((float) $monto, 2, ',', '.');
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
