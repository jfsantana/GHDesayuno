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
    private const RESERVA_INEXISTENTE = 50001;

    public function buscarReserva(string $numero): ?ReservaIcg
    {
        $id = $this->id($numero);

        if ($id === null) {
            return null;
        }

        $fila = $this->ejecutar('EXEC dbo.sp_gh_reserva ?, ?, ?', [...$this->hotel(), $id])[0] ?? null;

        return $fila ? $this->reserva($fila) : null;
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

        $reservas = [];

        // Lotes para no armar una lista demasiado larga.
        foreach (array_chunk($ids, 500) as $lote) {
            foreach ($this->ejecutar('EXEC dbo.sp_gh_estados ?, ?, ?', [...$this->hotel(), implode(',', $lote)]) as $fila) {
                $fila->titular = null;
                $reservas[(string) $fila->num_reserva] = $this->reserva($fila);
            }
        }

        return $reservas;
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

    private function reserva(object $fila): ReservaIcg
    {
        return new ReservaIcg(
            numero: (string) $fila->num_reserva,
            checkIn: CarbonImmutable::parse($fila->check_in)->startOfDay(),
            checkOut: CarbonImmutable::parse($fila->check_out)->startOfDay(),
            estado: (int) $fila->estado,
            titular: $this->texto($fila->titular ?? null),
        );
    }

    private function texto(?string $valor): ?string
    {
        $valor = $valor === null ? null : trim($valor);

        return $valor === '' ? null : $valor;
    }
}
