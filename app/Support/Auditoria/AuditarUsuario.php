<?php

namespace App\Support\Auditoria;

use App\Models\User;

/** Altas y cambios de usuarios (rol, restaurante, estado, clave). */
final class AuditarUsuario
{
    /** Cambios que no se auditan: los hace el propio sistema al entrar y salir. */
    private const IGNORADOS = ['remember_token', 'updated_at', 'email_verified_at'];

    public function created(User $usuario): void
    {
        Auditor::registrar('USUARIO_ALTA', $usuario, despues: $usuario->only(['usuario', 'name', 'email', 'rol', 'restaurante_id', 'activo']));
    }

    public function updated(User $usuario): void
    {
        $cambios = collect($usuario->getChanges())->except(self::IGNORADOS)->all();

        if ($cambios === []) {
            return;
        }

        $antes = collect($usuario->getOriginal())->only(array_keys($cambios))->all();
        $accion = array_key_exists('rol', $cambios) ? 'USUARIO_CAMBIO_ROL' : 'USUARIO_CAMBIO';

        Auditor::registrar($accion, $usuario, antes: $antes, despues: $cambios);
    }
}
