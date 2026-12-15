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

    /** @var array<string, string> */
    private array $tasas = [];

    private bool $caido = false;

    /** @var list<array{numero: string, telefono: ?string, correo: ?string}> */
    public array $correcciones = [];

    /**
     * Sin $lineas se crea una habitación coherente con el estado de la cabecera:
     * 5 Ocupada → habitación 101 ocupada con DI y 2 pax (check-in el día de entrada a las 15:00);
     * 6 → anulada; 10 → check out; otro → sin ocupar.
     *
     * @param  list<LineaReservaIcg>|null  $lineas
     */
    public function agregarReserva(
        string $numero,
        string $checkIn,
        string $checkOut,
        int $estado = 5,
        ?string $titular = 'Huésped de Prueba',
        ?string $telefono = '+584120000000',
        ?string $correo = 'huesped@prueba.test',
        ?string $telefonoOcupante = null,
        ?string $correoOcupante = null,
        ?array $lineas = null,
    ): ReservaIcg {
        $lineas ??= [self::linea(
            estado: match ($estado) {
                5 => LineaReservaIcg::OCUPADA,
                6 => LineaReservaIcg::ANULADA,
                10 => LineaReservaIcg::CHECK_OUT,
                default => 1,
            },
            entrada: $checkIn,
            salida: $checkOut,
        )];

        $this->reservas[$numero] = new ReservaIcg($numero, CarbonImmutable::parse($checkIn), CarbonImmutable::parse($checkOut), $estado, $titular, $lineas);
        $this->contactos[$numero] = new ContactoIcg($numero, $titular, $telefono, $correo, $telefonoOcupante, $correoOcupante);

        return $this->reservas[$numero];
    }

    /**
     * Habitación inventada. Si está ocupada o con check-out y no se indica, tiene habitación 101
     * y check-in el día de entrada a las 15:00; con check-out, salida el día de salida a las 12:00.
     */
    public static function linea(
        int $estado = LineaReservaIcg::OCUPADA,
        string $entrada = '2026-12-10',
        string $salida = '2026-12-12',
        ?int $habitacion = null,
        string $regimen = 'DI',
        int $pax = 2,
        int $ninos = 0,
        ?string $checkinEn = null,
        int $linea = 1,
        ?string $checkoutEn = null,
    ): LineaReservaIcg {
        $enCasa = in_array($estado, [LineaReservaIcg::OCUPADA, LineaReservaIcg::CHECK_OUT], true);

        return new LineaReservaIcg(
            linea: $linea,
            estado: $estado,
            habitacion: $habitacion ?? ($enCasa ? 100 + $linea : 0),
            regimen: $regimen,
            pax: $pax,
            ninos: $ninos,
            entrada: CarbonImmutable::parse($entrada)->startOfDay(),
            salida: CarbonImmutable::parse($salida)->startOfDay(),
            checkinEn: $enCasa ? CarbonImmutable::parse($checkinEn ?? $entrada.' 15:00') : null,
            checkoutEn: $estado === LineaReservaIcg::CHECK_OUT ? CarbonImmutable::parse($checkoutEn ?? $salida.' 12:00') : null,
        );
    }

    public function cambiarEstado(string $numero, int $estado): void
    {
        $r = $this->reservas[$numero];
        $this->reservas[$numero] = new ReservaIcg($r->numero, $r->checkIn, $r->checkOut, $estado, $r->titular, $r->lineas);
    }

    /** Reemplaza las habitaciones (check-in, check-out o anulación de una de ellas). */
    public function cambiarLineas(string $numero, LineaReservaIcg ...$lineas): void
    {
        $r = $this->reservas[$numero];
        $this->reservas[$numero] = new ReservaIcg($r->numero, $r->checkIn, $r->checkOut, $r->estado, $r->titular, array_values($lineas));
    }

    /** Tasa del dólar de un día en COTIZACIONES (fecha Y-m-d => tasa). */
    public function agregarTasa(string $fecha, string $tasa): void
    {
        $this->tasas[$fecha] = $tasa;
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

    public function tasa(CarbonImmutable $fecha): ?array
    {
        $this->verificar();
        $anteriores = array_filter($this->tasas, fn ($t, $dia) => $dia <= $fecha->toDateString(), ARRAY_FILTER_USE_BOTH);

        if ($anteriores === []) {
            return null;
        }

        krsort($anteriores);
        $dia = array_key_first($anteriores);

        return ['fecha' => CarbonImmutable::parse($dia), 'tasa' => $anteriores[$dia]];
    }

    private function verificar(): void
    {
        if ($this->caido) {
            throw IcgNoDisponible::por();
        }
    }
}
