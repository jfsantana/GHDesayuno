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

    /** @var array<string, ArticuloIcg> Artículos del ICG (Fase 4.7): los del hotel piloto, inventados. */
    private array $articulos = [];

    /** @var array<string, ContactoIcg> */
    private array $contactos = [];

    /** @var array<string, string> */
    private array $tasas = [];

    private bool $caido = false;

    private ?string $faltante = null;

    /** @var array<string, list<NocheIcg>> */
    private array $noches = [];

    /** @var array<string, list<AdicionalIcg>> */
    private array $adicionales = [];

    /** @var array<string, list<OcupanteIcg>> */
    private array $ocupantes = [];

    /** @var array<string, array<string, string|null>> */
    private array $campos = [];

    /** @var array<string, CarbonImmutable> Hora de la última modificación de cada reserva (HRESERVASCAB.MODIFICADO). */
    private array $modificado = [];

    /** @var list<string> */
    private array $cola = [];

    /** Reservas que fallan al leerse (como si el ICG se cayera solo para ellas). @var array<string, true> */
    private array $fallan = [];

    /** @var list<string> Cada reserva leída con buscarReserva, en orden (para comprobar qué se releyó). */
    public array $lecturas = [];

    /** @var list<array<string, mixed>> Correcciones de contacto (reserva u ocupante). */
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
        $this->modificar($numero);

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
        $this->modificar($numero);
    }

    /** Reemplaza las habitaciones (check-in, check-out o anulación de una de ellas). */
    public function cambiarLineas(string $numero, LineaReservaIcg ...$lineas): void
    {
        $r = $this->reservas[$numero];
        $this->reservas[$numero] = new ReservaIcg($r->numero, $r->checkIn, $r->checkOut, $r->estado, $r->titular, array_values($lineas));
        $this->modificar($numero);
    }

    /**
     * Noches de una habitación, de $entrada a $salida (sin incluir la salida), todas iguales.
     * Como el ICG, agrega también la fila del día de salida (con el mismo régimen y personas).
     */
    public function agregarNoches(
        string $numero,
        string $entrada,
        string $salida,
        int $linea = 1,
        string $regimen = 'DI',
        bool $conDesayuno = true,
        int $adultos = 2,
        int $ninos = 0,
        int $bebes = 0,
        ?string $codRegimen = null,
        bool $conAlmuerzo = false,
        bool $conCena = false,
    ): void {
        // Como en el ICG del piloto: DI = 2660 (Desayuno Inc), cualquier otro = 1 (solo alojamiento).
        // Para probar la 4.8: PC = 2700 (pensión completa) y MP = 2701 (media pensión: desayuno y cena).
        $codRegimen ??= match ($regimen) {
            'DI' => '2660',
            'PC' => '2700',
            'MP' => '2701',
            default => '1',
        };
        $conAlmuerzo = $conAlmuerzo || $regimen === 'PC';
        $conCena = $conCena || in_array($regimen, ['PC', 'MP'], true);

        $dia = CarbonImmutable::parse($entrada)->startOfDay();
        $fin = CarbonImmutable::parse($salida)->startOfDay();

        for (; $dia->lte($fin); $dia = $dia->addDay()) {
            $this->noches[$numero][] = new NocheIcg($linea, $dia, $regimen, $conDesayuno, $adultos, $ninos, $bebes, $codRegimen, $conAlmuerzo, $conCena);
        }

        $this->modificar($numero);
    }

    /** Reemplaza todas las noches de la reserva (cambio de pax o extensión en el ICG). */
    public function borrarNoches(string $numero): void
    {
        unset($this->noches[$numero]);
        $this->modificar($numero);
    }

    public function agregarAdicional(string $numero, string $fecha, float $unidades = 1, string $articulo = '2173', int $linea = 1, ?string $descripcion = 'DESAYUNO'): void
    {
        $this->adicionales[$numero][] = new AdicionalIcg($linea, CarbonImmutable::parse($fecha)->startOfDay(), $articulo, $descripcion, $unidades);
        $this->modificar($numero);
    }

    public function agregarOcupante(string $numero, int $linea, int $orden, ?string $nombre, bool $adulto = true, ?string $telefono = null, ?string $correo = null): void
    {
        $this->ocupantes[$numero][] = new OcupanteIcg($linea, $orden, $nombre, $adulto, $telefono, $correo);
    }

    /** @param  array<string, string|null>  $campos */
    public function ponerCamposLibres(string $numero, array $campos): void
    {
        $this->campos[$numero] = array_change_key_case($campos, CASE_UPPER);
    }

    /** Marca la reserva como modificada ahora (o a esa hora) y la anota en la cola, como el disparador. */
    public function modificar(string $numero, ?string $momento = null): void
    {
        $this->modificado[$numero] = $momento ? CarbonImmutable::parse($momento) : CarbonImmutable::now();

        if (! in_array($numero, $this->cola, true)) {
            $this->cola[] = $numero;
        }
    }

    public function vaciarCola(): void
    {
        $this->cola = [];
    }

    /** La lectura de esa reserva falla como si el ICG no respondiera. */
    public function hacerFallar(string $numero, bool $falla = true): void
    {
        if ($falla) {
            $this->fallan[$numero] = true;
        } else {
            unset($this->fallan[$numero]);
        }
    }

    /** Tasa del dólar de un día en COTIZACIONES (fecha Y-m-d => tasa). */
    public function agregarTasa(string $fecha, string $tasa): void
    {
        $this->tasas[$fecha] = $tasa;
    }

    /** A partir de aquí toda llamada falla como si en la base puente faltara ese procedimiento (SQL Server 2812). */
    public function simularFaltaProcedimiento(?string $procedimiento = 'sp_gh_articulos'): void
    {
        $this->faltante = $procedimiento;
    }

    /** A partir de aquí toda llamada falla como si el ICG no respondiera. */
    public function simularCaida(bool $caido = true): void
    {
        $this->caido = $caido;
    }

    public function buscarReserva(string $numero): ?ReservaIcg
    {
        $this->verificar(trim($numero));
        $this->lecturas[] = trim($numero);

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

    public function noches(string $numero): array
    {
        $this->verificar($numero);

        return $this->noches[$numero] ?? [];
    }

    public function adicionales(string $numero, array $articulos): array
    {
        $this->verificar($numero);

        return array_values(array_filter($this->adicionales[$numero] ?? [], fn (AdicionalIcg $a) => in_array($a->articulo, array_map('strval', $articulos), true)));
    }

    public function ocupantes(string $numero): array
    {
        $this->verificar($numero);

        return $this->ocupantes[$numero] ?? [];
    }

    public function camposLibres(string $numero): array
    {
        $this->verificar($numero);

        return $this->campos[$numero] ?? (isset($this->reservas[$numero]) ? ['CARGOCOMTC' => 'F', 'LIMITE_CARTA' => '200'] : []);
    }

    public function actualizarOcupante(string $numero, int $linea, int $orden, ?string $telefono, ?string $correo): ContactoAnterior
    {
        $this->verificar($numero);

        foreach ($this->ocupantes[$numero] ?? [] as $i => $o) {
            if ($o->linea === $linea && $o->orden === $orden) {
                $this->ocupantes[$numero][$i] = new OcupanteIcg($linea, $orden, $o->nombre, $o->adulto, $telefono ?? $o->telefono, $correo ?? $o->correo);
                $this->correcciones[] = ['numero' => $numero, 'linea' => $linea, 'orden' => $orden, 'telefono' => $telefono, 'correo' => $correo];

                return new ContactoAnterior($o->telefono, $o->correo);
            }
        }

        throw new ReservaInexistente($numero);
    }

    public function modificadas(?CarbonImmutable $desde, CarbonImmutable $salidaDesde): array
    {
        $this->verificar();
        $lista = [];

        foreach ($this->reservas as $numero => $r) {
            $modificado = $this->modificado[$numero] ?? null;
            $vale = $desde === null ? ! $r->cabeceraAnulada() : ($modificado && $modificado->gte($desde));

            if ($vale && $r->checkOut->gte($salidaDesde->startOfDay())) {
                $lista[] = ['numero' => (string) $numero, 'modificado' => $modificado];
            }
        }

        usort($lista, fn ($a, $b) => $a['modificado'] <=> $b['modificado']);

        return $lista;
    }

    public function tomarCola(int $maximo = 200): array
    {
        $this->verificar();
        $tomadas = array_slice($this->cola, 0, $maximo);
        $this->cola = array_values(array_slice($this->cola, $maximo));

        return $tomadas;
    }

    public function agregarArticulo(string $codigo, ?string $descripcion, bool $esRegimen = false, bool $conDesayuno = false, bool $conAlmuerzo = false, bool $conCena = false): void
    {
        $this->articulos[$codigo] = new ArticuloIcg($codigo, $descripcion, $esRegimen, $conDesayuno, $conAlmuerzo, $conCena);
    }

    public function articulos(string $buscar): array
    {
        $this->verificar();
        $texto = mb_strtolower(trim($buscar));

        return collect($this->catalogo())
            ->filter(fn (ArticuloIcg $a) => $texto === '' || str_contains($a->codigo, $texto) || str_contains(mb_strtolower((string) $a->descripcion), $texto))
            ->sortBy(fn (ArticuloIcg $a) => [$a->esRegimen ? 0 : 1, $a->descripcion])->take(30)->values()->all();
    }

    public function articulo(string $codigo): ?ArticuloIcg
    {
        $this->verificar();

        return $this->catalogo()[$codigo] ?? null;
    }

    /** @return array<string, ArticuloIcg> */
    private function catalogo(): array
    {
        return $this->articulos + [
            '2660' => new ArticuloIcg('2660', 'Desayuno Inc', true, true),
            '1' => new ArticuloIcg('1', 'S A', true, false),
            '2173' => new ArticuloIcg('2173', 'DESAYUNO'),
            '2700' => new ArticuloIcg('2700', 'Pension Completa', true, true, true, true),
            '2701' => new ArticuloIcg('2701', 'Media Pension', true, true, false, true),
            '1969' => new ArticuloIcg('1969', 'CENAS'),
            '1980' => new ArticuloIcg('1980', 'ALMUERZO'),
        ];
    }

    public function responde(): bool
    {
        return ! $this->caido;
    }

    private function verificar(?string $numero = null): void
    {
        if ($this->faltante !== null) {
            throw IcgNoDisponible::por(new \PDOException("Could not find stored procedure 'dbo.{$this->faltante}'."));
        }

        if ($this->caido || ($numero !== null && isset($this->fallan[$numero]))) {
            throw IcgNoDisponible::por();
        }
    }
}
