<?php

namespace App\Support\Auditoria;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Str;

/** Deja en la auditoría cada entrada, salida, clave errada y bloqueo. */
final class AuditarAcceso
{
    public static function entrada(Login $evento): void
    {
        Auditor::registrar('LOGIN', 'users', $evento->user->getAuthIdentifier(),
            despues: ['recordar' => $evento->remember], usuarioId: $evento->user->getAuthIdentifier());
    }

    public static function salida(Logout $evento): void
    {
        if ($evento->user) {
            Auditor::registrar('LOGOUT', 'users', $evento->user->getAuthIdentifier(), usuarioId: $evento->user->getAuthIdentifier());
        }
    }

    /** Clave errada, usuario inexistente o desactivado. Se guarda el usuario escrito, nunca la clave. */
    public static function fallo(Failed $evento): void
    {
        Auditor::registrar('LOGIN_FALLIDO', 'users', $evento->user?->getAuthIdentifier(),
            despues: ['usuario' => Str::limit((string) ($evento->credentials['usuario'] ?? ''), 50, '')]);
    }

    public static function bloqueo(Lockout $evento): void
    {
        Auditor::registrar('LOGIN_BLOQUEADO', 'users',
            despues: ['usuario' => Str::limit((string) $evento->request->input('usuario', ''), 50, '')]);
    }
}
