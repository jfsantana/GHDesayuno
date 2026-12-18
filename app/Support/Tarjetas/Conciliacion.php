<?php

namespace App\Support\Tarjetas;

use App\Models\ReservaHabitacion;
use App\Models\ReservaRef;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Auditoria\Auditor;
use App\Support\Icg\LineaReservaIcg;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Conciliación de la contingencia con la habitación (V0.1 R29, Fase 4.4).
 * - Cuando el ICG trae el ticket de una habitación que tiene una contingencia activa, la contingencia queda
 *   "por conciliar", ligada a ese ticket: desde ahí los dos comparten lo entregado (CupoHabitacion).
 * - Recepción la concilia; si no, el sistema lo hace al terminar el día (Jesús, 2026-12-17).
 * - Al conciliar, la contingencia deja de servir en caja y recibe la reserva de la habitación.
 */
class Conciliacion
{
    /** Liga las contingencias activas de las habitaciones de la reserva con su ticket. */
    public function marcar(ReservaRef $ref): int
    {
        $marcadas = 0;

        $tickets = Tarjeta::where('reserva_ref_id', $ref->id)->where('tipo', Tarjeta::HABITACION)->whereNotNull('linea')
            ->whereNotNull('habitacion')->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)->get();

        foreach ($tickets as $ticket) {
            $contingencias = Tarjeta::where('tipo', Tarjeta::CONTINGENCIA)->where('habitacion', $ticket->habitacion)
                ->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)->whereNull('conciliada_con_id')
                // Solo si la contingencia cae dentro de la estadía de esa habitación (el número se reusa entre reservas).
                ->whereDate('valido_desde', '<=', $ticket->valido_hasta)->whereDate('valido_hasta', '>=', $ticket->valido_desde)
                ->where(fn ($q) => $q->whereNull('num_reserva_declarada')->orWhere('num_reserva_declarada', $ref->num_reserva))
                ->get();

            foreach ($contingencias as $c) {
                $c->update(['conciliada_con_id' => $ticket->id, 'por_conciliar_en' => now()]);
                Auditor::registrar('CONTINGENCIA_POR_CONCILIAR', $c, despues: [
                    'codigo' => $c->codigo, 'habitacion' => $c->habitacion, 'ticket_habitacion' => $ticket->codigo,
                ], usuarioId: null);
                $marcadas++;
            }
        }

        return $marcadas;
    }

    /** Recepción (con $usuario) o el sistema (sin usuario) cierran la contingencia. */
    public function conciliar(Tarjeta $contingencia, ?User $usuario): void
    {
        DB::transaction(function () use ($contingencia, $usuario) {
            $fila = Tarjeta::whereKey($contingencia->id)->lockForUpdate()->firstOrFail();

            if (! $fila->porConciliar()) {
                throw new NoSePuedeEmitir('Este ticket no está por conciliar.');
            }

            $habitacion = Tarjeta::findOrFail($fila->conciliada_con_id);
            $fila->update([
                'estado' => Tarjeta::CONCILIADA, 'conciliada_en' => now(), 'conciliada_por' => $usuario?->id,
                'reserva_ref_id' => $habitacion->reserva_ref_id,
            ]);
            Auditor::registrar('CONTINGENCIA_CONCILIADA', $fila, despues: [
                'codigo' => $fila->codigo, 'ticket_habitacion' => $habitacion->codigo, 'automatica' => $usuario === null,
            ], usuarioId: $usuario?->id);
            $contingencia->setRawAttributes($fila->getAttributes(), true);
        });
    }

    /** Al terminar el día: concilia sola las que quedaron por conciliar antes de hoy. */
    public function conciliarPendientes(): int
    {
        $n = 0;

        foreach (Tarjeta::where('tipo', Tarjeta::CONTINGENCIA)->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)
            ->whereNotNull('por_conciliar_en')->where('por_conciliar_en', '<', CarbonImmutable::today())->get() as $c) {
            $this->conciliar($c, null);
            $n++;
        }

        return $n;
    }

    /** La contingencia sigue sin ticket de habitación pero el ICG ya muestra esa habitación ocupada y sin desayunos. */
    public static function habitacionSinDesayunos(Tarjeta $contingencia): bool
    {
        if ($contingencia->tipo !== Tarjeta::CONTINGENCIA || $contingencia->conciliada_con_id !== null || ! $contingencia->estaActiva()) {
            return false;
        }

        return ReservaHabitacion::where('habitacion', $contingencia->habitacion)->where('estado', LineaReservaIcg::OCUPADA)
            ->whereDoesntHave('derechos', fn ($q) => $q->where('cantidad', '>', 0))->exists();
    }

    /** @return Collection<int, Tarjeta> */
    public static function pendientes()
    {
        return Tarjeta::with(['beneficiario', 'conciliadaCon'])->where('tipo', Tarjeta::CONTINGENCIA)
            ->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)->whereNotNull('por_conciliar_en')->orderBy('por_conciliar_en')->get();
    }
}
