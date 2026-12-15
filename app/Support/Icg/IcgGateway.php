<?php

namespace App\Support\Icg;

/**
 * Única puerta al ICG (docs/ICG.md). En pruebas se usa IcgFalso: nunca el ICG real.
 * Toda falla de conexión lanza IcgNoDisponible.
 */
interface IcgGateway
{
    /** Reserva por su número del ICG (IDRESERVA); null si no existe. */
    public function buscarReserva(string $numero): ?ReservaIcg;

    /** Datos de contacto de la reserva; null si no existe. */
    public function contacto(string $numero): ?ContactoIcg;

    /**
     * Corrige teléfono y/o correo de la reserva en el ICG. Null no cambia el campo.
     * Devuelve los valores anteriores.
     */
    public function actualizarContacto(string $numero, ?string $telefono, ?string $correo): ContactoAnterior;

    /**
     * Estado actual de varias reservas. Las que no existen no vienen.
     *
     * @param  list<string>  $numeros
     * @return array<string, ReservaIcg>
     */
    public function estados(array $numeros): array;
}
