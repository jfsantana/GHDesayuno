<?php

namespace App\Support\Icg;

/** Valores que tenía la reserva antes de corregir el contacto. */
final class ContactoAnterior
{
    public function __construct(
        public readonly ?string $telefono,
        public readonly ?string $correo,
    ) {}
}
