<?php

namespace App\Support;

/** Contactos enmascarados para mostrar y para el historial (CLAUDE.md: no se guardan completos). */
final class Enmascarar
{
    /** juan.perez@gmail.com → ju********@gmail.com */
    public static function correo(?string $correo): ?string
    {
        if ($correo === null || ! str_contains($correo, '@')) {
            return null;
        }

        [$usuario, $dominio] = explode('@', $correo, 2);
        $visibles = min(2, max(1, mb_strlen($usuario) - 1));

        return mb_substr($usuario, 0, $visibles).str_repeat('*', max(3, mb_strlen($usuario) - $visibles)).'@'.$dominio;
    }

    /** +584121234567 → +58412****567 */
    public static function telefono(?string $telefono): ?string
    {
        if ($telefono === null || $telefono === '') {
            return null;
        }

        $largo = mb_strlen($telefono);

        if ($largo <= 6) {
            return str_repeat('*', $largo);
        }

        $inicio = min(6, (int) floor($largo / 2) - 1);

        return mb_substr($telefono, 0, $inicio).str_repeat('*', $largo - $inicio - 3).mb_substr($telefono, -3);
    }
}
