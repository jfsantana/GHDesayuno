<?php

namespace App\Support\Icg;

use Carbon\CarbonImmutable;

/**
 * ICG en memoria para pruebas y desarrollo sin conexión. Solo datos inventados.
 */
class IcgFalso implements IcgGateway
{
    /** @var array<string, ReservaIcg> */
    private array $reservas = [];

    /** @var array<string, ContactoIcg> */
    private array $contactos = [];

    private bool $caido = false;

    /** @var list<array{numero: string, telefono: ?string, correo: ?string}> */
    public array $correcciones = [];

    public function agregarReserva(
        string $numero,
        string $checkIn,
        string $checkOut,
        int $estado = 3,
        ?string $titular = 'Huésped de Prueba',
        ?string $telefono = '+584120000000',
        ?string $correo = 'huesped@prueba.test',
        ?string $telefonoOcupante = null,
        ?string $correoOcupante = null,
    ): ReservaIcg {
        $this->reservas[$numero] = new ReservaIcg($numero, CarbonImmutable::parse($checkIn), CarbonImmutable::parse($checkOut), $estado, $titular);
        $this->contactos[$numero] = new ContactoIcg($numero, $titular, $telefono, $correo, $telefonoOcupante, $correoOcupante);

        return $this->reservas[$numero];
    }

    public function cambiarEstado(string $numero, int $estado): void
    {
        $r = $this->reservas[$numero];
        $this->reservas[$numero] = new ReservaIcg($r->numero, $r->checkIn, $r->checkOut, $estado, $r->titular);
    }

    /** A partir de aquí toda llamada falla como si el ICG no respondiera. */
    public function simularCaida(bool $caido = true): void
    {
        $this->caido = $caido;
    }

    public function buscarReserva(string $numero): ?ReservaIcg
    {
        $this->verificar();

        return $this->reservas[trim($numero)] ?? null;
    }

    public function contacto(string $numero): ?ContactoIcg
    {
        $this->verificar();

        return $this->contactos[trim($numero)] ?? null;
    }

    public function actualizarContacto(string $numero, ?string $telefono, ?string $correo): ContactoAnterior
    {
        $this->verificar();
        $actual = $this->contactos[$numero] ?? throw new ReservaInexistente($numero);

        $this->contactos[$numero] = new ContactoIcg(
            $numero, $actual->titular, $telefono ?? $actual->telefonoReserva, $correo ?? $actual->correoReserva,
            $actual->telefonoOcupante, $actual->correoOcupante,
        );
        $this->correcciones[] = ['numero' => $numero, 'telefono' => $telefono, 'correo' => $correo];

        return new ContactoAnterior($actual->telefonoReserva, $actual->correoReserva);
    }

    public function estados(array $numeros): array
    {
        $this->verificar();

        return array_intersect_key($this->reservas, array_flip(array_map('strval', $numeros)));
    }

    private function verificar(): void
    {
        if ($this->caido) {
            throw IcgNoDisponible::por();
        }
    }
}
