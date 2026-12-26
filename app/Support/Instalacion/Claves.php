<?php

namespace App\Support\Instalacion;

/**
 * Claves largas y al azar para las cuentas que crea el asistente (Fase 4.10).
 *
 * Usan solo letras, números y "-_.@%+": sirven sin comillas en el .env, en MySQL y en SQL Server,
 * y cumplen la política de complejidad de Windows (mayúscula, minúscula, número y símbolo).
 */
final class Claves
{
    private const MAYUSCULAS = 'ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const MINUSCULAS = 'abcdefghijkmnopqrstuvwxyz';

    private const NUMEROS = '23456789';

    private const SIMBOLOS = '-_.@%+';

    public static function generar(int $largo = 32): string
    {
        $largo = max(16, $largo);
        $todos = self::MAYUSCULAS.self::MINUSCULAS.self::NUMEROS.self::SIMBOLOS;

        $clave = [
            self::una(self::MAYUSCULAS),
            self::una(self::MINUSCULAS),
            self::una(self::NUMEROS),
            self::una(self::SIMBOLOS),
        ];

        while (count($clave) < $largo) {
            $clave[] = self::una($todos);
        }

        // Mezcla con random_int (shuffle no es criptográfico). La primera es letra: algunas consolas
        // leen un "-" inicial como opción.
        for ($i = count($clave) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$clave[$i], $clave[$j]] = [$clave[$j], $clave[$i]];
        }

        foreach ($clave as $i => $letra) {
            if (ctype_alpha($letra)) {
                [$clave[0], $clave[$i]] = [$clave[$i], $clave[0]];
                break;
            }
        }

        return implode('', $clave);
    }

    /** Código de un solo uso para entrar a /instalar: 4 grupos de 4, sin letras que se confunden. */
    public static function codigo(): string
    {
        $letras = self::MAYUSCULAS.self::NUMEROS;
        $grupos = [];

        for ($g = 0; $g < 4; $g++) {
            $grupo = '';
            for ($i = 0; $i < 4; $i++) {
                $grupo .= self::una($letras);
            }
            $grupos[] = $grupo;
        }

        return implode('-', $grupos);
    }

    private static function una(string $de): string
    {
        return $de[random_int(0, strlen($de) - 1)];
    }
}
