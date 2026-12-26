<?php

namespace App\Support\Icg;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;
use Throwable;

/**
 * ICG real: solo ejecuta los procedimientos firmados de la base puente (database/icg/).
 * Nunca consulta tablas del ICG.
 */
class IcgSqlServer implements IcgGateway
{
    /** Error 50001 de sp_gh_actualizar_contacto: la reserva no existe. */
    /** Los que instala database/icg/01_procedimientos.sql y firma 02_firma.sql (mismo orden que @procs). */
    public const PROCEDIMIENTOS = [
        'sp_gh_reserva', 'sp_gh_contacto', 'sp_gh_estados', 'sp_gh_actualizar_contacto', 'sp_gh_tasa',
        'sp_gh_noches', 'sp_gh_adicionales', 'sp_gh_ocupantes', 'sp_gh_campos_libres', 'sp_gh_modificadas', 'sp_gh_cola_tomar',
        'sp_gh_actualizar_ocupante', 'sp_gh_articulos',
    ];

    private const RESERVA_INEXISTENTE = 50001;

    /** Error 50002 de sp_gh_actualizar_ocupante: el ocupante no existe. */
    private const OCUPANTE_INEXISTENTE = 50002;

    public function buscarReserva(string $numero): ?ReservaIcg
    {
        $id = $this->id($numero);

        if ($id === null) {
            return null;
        }

        $filas = $this->ejecutar('EXEC dbo.sp_gh_reserva ?, ?, ?', [...$this->hotel(), $id]);

        return $filas ? $this->reserva($filas) : null;
    }

    public function contacto(string $numero): ?ContactoIcg
    {
        $id = $this->id($numero);

        if ($id === null) {
            return null;
        }

        $fila = $this->ejecutar('EXEC dbo.sp_gh_contacto ?, ?, ?', [...$this->hotel(), $id])[0] ?? null;

        if (! $fila) {
            return null;
        }

        return new ContactoIcg(
            numero: (string) $fila->num_reserva,
            titular: $this->texto($fila->titular),
            telefonoReserva: $this->texto($fila->telefono_reserva),
            correoReserva: $this->texto($fila->correo_reserva),
            telefonoOcupante: $this->texto($fila->telefono_ocupante),
            correoOcupante: $this->texto($fila->correo_ocupante),
        );
    }

    public function responde(): bool
    {
        try {
            return $this->conexion()->selectOne('SELECT 1 AS ok') !== null;
        } catch (Throwable) {
            return false;
        }
    }

    public function actualizarContacto(string $numero, ?string $telefono, ?string $correo): ContactoAnterior
    {
        $id = $this->id($numero) ?? throw new ReservaInexistente($numero);

        try {
            $fila = $this->conexion()->select('EXEC dbo.sp_gh_actualizar_contacto ?, ?, ?, ?, ?', [...$this->hotel(), $id, $telefono, $correo])[0] ?? null;
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === self::RESERVA_INEXISTENTE || str_contains($e->getMessage(), 'no existe en el ICG')) {
                throw new ReservaInexistente($numero);
            }

            throw IcgNoDisponible::por($e);
        } catch (Throwable $e) {
            throw IcgNoDisponible::por($e);
        }

        // Valores tal cual estaban (sin recortar), para poder devolverlos exactos si hiciera falta.
        return new ContactoAnterior($fila?->telefono_antes, $fila?->correo_antes);
    }

    public function estados(array $numeros): array
    {
        $ids = array_values(array_unique(array_filter(array_map($this->id(...), $numeros), fn ($id) => $id !== null)));

        if ($ids === []) {
            return [];
        }

        $filas = [];

        // Lotes para no armar una lista demasiado larga. Una fila por habitación.
        foreach (array_chunk($ids, 500) as $lote) {
            foreach ($this->ejecutar('EXEC dbo.sp_gh_estados ?, ?, ?', [...$this->hotel(), implode(',', $lote)]) as $fila) {
                $filas[(string) $fila->num_reserva][] = $fila;
            }
        }

        return array_map($this->reserva(...), $filas);
    }

    public function tasa(CarbonImmutable $fecha): ?array
    {
        $fila = $this->ejecutar('EXEC dbo.sp_gh_tasa ?, ?', [(int) config('desayunos.icg.moneda_dolar'), $fecha->toDateString()])[0] ?? null;

        return $fila ? ['fecha' => CarbonImmutable::parse($fila->fecha)->startOfDay(), 'tasa' => (string) $fila->tasa] : null;
    }

    public function noches(string $numero): array
    {
        $id = $this->id($numero);

        if ($id === null) {
            return [];
        }

        return array_map(fn ($f) => new NocheIcg(
            linea: (int) $f->linea,
            fecha: CarbonImmutable::parse($f->fecha)->startOfDay(),
            regimen: $this->texto($f->regimen),
            conDesayuno: (bool) $f->con_desayuno,
            adultos: (int) $f->adultos,
            ninos: (int) $f->ninos,
            bebes: (int) $f->bebes,
            codRegimen: $f->cod_regimen === null ? null : (string) $f->cod_regimen,
            conAlmuerzo: (bool) ($f->con_almuerzo ?? false),
            conCena: (bool) ($f->con_cena ?? false),
        ), $this->ejecutar('EXEC dbo.sp_gh_noches ?, ?, ?', [...$this->hotel(), $id]));
    }

    public function adicionales(string $numero, array $articulos): array
    {
        $id = $this->id($numero);
        $articulos = array_values(array_filter($articulos, fn ($a) => preg_match('/^\d{1,9}$/', (string) $a)));

        if ($id === null || $articulos === []) {
            return [];
        }

        return array_map(fn ($f) => new AdicionalIcg(
            linea: (int) $f->linea,
            fecha: CarbonImmutable::parse($f->fecha)->startOfDay(),
            articulo: (string) $f->articulo,
            descripcion: $this->texto($f->descripcion),
            unidades: (float) $f->unidades,
        ), $this->ejecutar('EXEC dbo.sp_gh_adicionales ?, ?, ?, ?', [...$this->hotel(), $id, implode(',', $articulos)]));
    }

    public function ocupantes(string $numero): array
    {
        $id = $this->id($numero);

        if ($id === null) {
            return [];
        }

        return array_map(fn ($f) => new OcupanteIcg(
            linea: (int) $f->linea,
            orden: (int) $f->orden,
            nombre: $this->texto($f->nombre),
            adulto: (bool) $f->adulto,
            telefono: $this->texto($f->telefono),
            correo: $this->texto($f->correo),
        ), $this->ejecutar('EXEC dbo.sp_gh_ocupantes ?, ?, ?', [...$this->hotel(), $id]));
    }

    public function camposLibres(string $numero): array
    {
        $id = $this->id($numero);
        $fila = $id === null ? null : ($this->ejecutar('EXEC dbo.sp_gh_campos_libres ?, ?, ?', [...$this->hotel(), $id])[0] ?? null);

        if (! $fila) {
            return [];
        }

        $campos = [];

        foreach ((array) $fila as $campo => $valor) {
            $campos[mb_strtoupper($campo)] = $valor === null ? null : trim((string) $valor);
        }

        return $campos;
    }

    public function modificadas(?CarbonImmutable $desde, CarbonImmutable $salidaDesde): array
    {
        $filas = $this->ejecutar('EXEC dbo.sp_gh_modificadas ?, ?, ?, ?', [
            ...$this->hotel(), $desde?->format('Y-m-d H:i:s.v'), $salidaDesde->toDateString(),
        ]);

        return array_map(fn ($f) => [
            'numero' => (string) $f->num_reserva,
            'modificado' => $f->modificado ? CarbonImmutable::parse($f->modificado) : null,
        ], $filas);
    }

    public function tomarCola(int $maximo = 200): array
    {
        return array_map(fn ($f) => (string) $f->num_reserva, $this->ejecutar('EXEC dbo.sp_gh_cola_tomar ?, ?, ?', [...$this->hotel(), $maximo]));
    }

    public function actualizarOcupante(string $numero, int $linea, int $orden, ?string $telefono, ?string $correo): ContactoAnterior
    {
        $id = $this->id($numero) ?? throw new ReservaInexistente($numero);

        try {
            $fila = $this->conexion()->select('EXEC dbo.sp_gh_actualizar_ocupante ?, ?, ?, ?, ?, ?, ?', [...$this->hotel(), $id, $linea, $orden, $telefono, $correo])[0] ?? null;
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === self::OCUPANTE_INEXISTENTE || str_contains($e->getMessage(), 'ocupante no existe')) {
                throw new ReservaInexistente($numero);
            }

            throw IcgNoDisponible::por($e);
        } catch (Throwable $e) {
            throw IcgNoDisponible::por($e);
        }

        return new ContactoAnterior($fila?->telefono_antes, $fila?->correo_antes);
    }

    /** IDRESERVA es entero: cualquier otra cosa no es una reserva del ICG. */
    private function id(string $numero): ?int
    {
        $numero = trim($numero);

        return preg_match('/^\d{1,9}$/', $numero) ? (int) $numero : null;
    }

    /** @return array{0: int, 1: string} */
    private function hotel(): array
    {
        return [(int) config('desayunos.icg.id_hotel'), (string) config('desayunos.icg.serie')];
    }

    public function articulos(string $buscar): array
    {
        return array_map(fn ($f) => $this->articuloDe($f), $this->ejecutar('EXEC dbo.sp_gh_articulos ?, NULL', [mb_substr(trim($buscar), 0, 60)]));
    }

    public function articulo(string $codigo): ?ArticuloIcg
    {
        if (! preg_match('/^\d{1,9}$/', $codigo)) {
            return null;
        }

        $fila = $this->ejecutar('EXEC dbo.sp_gh_articulos NULL, ?', [(int) $codigo])[0] ?? null;

        return $fila ? $this->articuloDe($fila) : null;
    }

    private function articuloDe(object $f): ArticuloIcg
    {
        return new ArticuloIcg((string) $f->codigo, $this->texto($f->descripcion), (bool) $f->es_regimen, (bool) $f->con_desayuno, (bool) ($f->con_almuerzo ?? false), (bool) ($f->con_cena ?? false));
    }

    private function ejecutar(string $sql, array $parametros): array
    {
        try {
            return $this->conexion()->select($sql, $parametros);
        } catch (QueryException|PDOException $e) {
            throw IcgNoDisponible::por($e);
        }
    }

    private function conexion(): ConnectionInterface
    {
        if (blank(config('database.connections.icg.host'))) {
            throw IcgNoDisponible::por();
        }

        try {
            return DB::connection('icg');
        } catch (Throwable $e) {
            throw IcgNoDisponible::por($e);
        }
    }

    /** @param  list<object>  $filas  Una por habitación, con la cabecera repetida. */
    private function reserva(array $filas): ReservaIcg
    {
        $cabecera = $filas[0];
        $lineas = [];

        foreach ($filas as $fila) {
            if ($fila->linea === null) {
                continue; // Reserva sin habitaciones.
            }

            $lineas[] = new LineaReservaIcg(
                linea: (int) $fila->linea,
                estado: (int) $fila->estado_linea,
                habitacion: (int) ($fila->habitacion ?? 0),
                regimen: $this->texto($fila->regimen),
                pax: (int) ($fila->pax ?? 0),
                ninos: (int) ($fila->ninos ?? 0),
                entrada: CarbonImmutable::parse($fila->entrada)->startOfDay(),
                salida: CarbonImmutable::parse($fila->salida)->startOfDay(),
                checkinEn: $fila->checkin_en ? CarbonImmutable::parse($fila->checkin_en) : null,
                checkoutEn: ($fila->checkout_en ?? null) ? CarbonImmutable::parse($fila->checkout_en) : null,
            );
        }

        return new ReservaIcg(
            numero: (string) $cabecera->num_reserva,
            checkIn: CarbonImmutable::parse($cabecera->check_in)->startOfDay(),
            checkOut: CarbonImmutable::parse($cabecera->check_out)->startOfDay(),
            estado: (int) $cabecera->estado,
            titular: $this->texto($cabecera->titular ?? null),
            lineas: $lineas,
        );
    }

    private function texto(?string $valor): ?string
    {
        $valor = $valor === null ? null : trim($valor);

        return $valor === '' ? null : $valor;
    }
}
