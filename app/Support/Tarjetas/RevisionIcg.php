<?php

namespace App\Support\Tarjetas;

use App\Models\Hotel;
use App\Models\Tarjeta;
use App\Support\Auditoria\Auditor;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Icg\LineaReservaIcg;
use App\Support\Icg\ReservaIcg;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Proceso de cada 15 minutos (CLAUDE.md regla 7c): mira en el ICG las reservas de las tarjetas
 * activas o en anulación y anula, vence, reenvía o avisa según lo que encuentre.
 */
class RevisionIcg
{
    public function __construct(
        private readonly IcgGateway $icg,
        private readonly Anulacion $anulacion,
        private readonly Emision $emision,
    ) {}

    /** @return array{anuladas: int, vencidas: int, reenviadas: int, avisos: int, revisadas: int} */
    public function correr(): array
    {
        $resumen = ['anuladas' => 0, 'vencidas' => 0, 'reenviadas' => 0, 'avisos' => 0, 'revisadas' => 0];
        $tarjetas = Tarjeta::with('reserva')->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)->get();

        if ($tarjetas->isEmpty()) {
            return $resumen;
        }

        try {
            $reservas = $this->icg->estados($tarjetas->pluck('reserva.num_reserva')->unique()->values()->all());
        } catch (IcgNoDisponible) {
            // Sin ICG no se cambia nada: se intenta en la siguiente vuelta.
            Log::warning('Revisión de tarjetas: el ICG no respondió, se reintenta en la siguiente vuelta.');

            return $resumen;
        }

        $hoy = CarbonImmutable::today();
        $cierre = substr((string) (Hotel::actual()?->desayuno_cierre ?? '10:30'), 0, 5);
        // Pasado el cierre, el día del check-out ya no deja desayuno (DECISIONES §2.19).
        $hoyCerrado = now()->format('H:i') > $cierre;

        foreach ($tarjetas as $tarjeta) {
            $reserva = $reservas[$tarjeta->reserva->num_reserva] ?? null;
            $resumen['revisadas']++;

            if ($reserva === null) {
                // Toda reserva está en el ICG: si no vino, fue una lectura incompleta. No se cambia nada.
                Log::warning('Revisión de tarjetas: la reserva de la tarjeta '.$tarjeta->id.' no vino del ICG; se reintenta en la siguiente vuelta.');

                continue;
            }

            if ($reserva->estaAnulada()) {
                $this->anulacion->porIcg($tarjeta);
                $resumen['anuladas']++;

                continue;
            }

            if ($reserva->terminoEstadia($hoy, $hoyCerrado)) {
                $this->anulacion->vencer($tarjeta, $this->noConsumidos($tarjeta, $reserva, $hoy, $cierre));
                $resumen['vencidas']++;

                continue;
            }

            if ($motivo = $reserva->motivoSinServicio($hoy)) {
                $resumen['avisos'] += $this->avisar($tarjeta, $motivo);

                continue;
            }

            $tarjeta->reserva->update(['alerta_cancelacion_en' => null, 'revisada_en' => now()]);

            if ($tarjeta->estado === Tarjeta::ACTIVA && self::firma($reserva) !== self::firma($tarjeta->reserva->comoReservaIcg())) {
                $this->emision->reenviarPorCambio($tarjeta, $reserva);
                $resumen['reenviadas']++;
            }
        }

        return $resumen;
    }

    /** La reserva ya no da desayuno pero no está anulada (por ejemplo, volvió a "sin llegar"): solo avisa, una vez. */
    private function avisar(Tarjeta $tarjeta, string $motivo): int
    {
        if ($tarjeta->reserva->alerta_cancelacion_en !== null) {
            return 0;
        }

        $tarjeta->reserva->update(['alerta_cancelacion_en' => now(), 'revisada_en' => now()]);
        Auditor::registrar('AVISO_RESERVA_ICG', $tarjeta, despues: ['codigo' => $tarjeta->codigo, 'motivo' => $motivo], usuarioId: null);

        return 1;
    }

    /** Fechas, habitaciones y personas de las habitaciones no anuladas: si cambian, se reenvía la tarjeta. */
    public static function firma(ReservaIcg $reserva): string
    {
        $lineas = array_values(array_filter($reserva->lineas, fn (LineaReservaIcg $l) => ! $l->anuladaONoShow()));
        $datos = array_map(fn (LineaReservaIcg $l) => [
            $l->linea, $l->habitacion, $l->pax, $l->ninos, $l->entrada->toDateString(), $l->salida->toDateString(), mb_strtoupper(trim((string) $l->regimen)),
        ], $lineas);
        sort($datos);

        return sha1(json_encode($datos));
    }

    /** Desayunos que le tocaban desde el primer día de la tarjeta hasta hoy, menos los entregados. */
    private function noConsumidos(Tarjeta $tarjeta, ReservaIcg $reserva, CarbonImmutable $hoy, string $cierre): int
    {
        $tocaban = 0;
        $dia = CarbonImmutable::parse($tarjeta->valido_desde->toDateString());
        $hasta = min($hoy, CarbonImmutable::parse($tarjeta->valido_hasta->toDateString()));

        for (; $dia->lte($hasta); $dia = $dia->addDay()) {
            $tocaban += $reserva->desayunosQueTocaban($dia, $cierre);
        }

        return max(0, $tocaban - (int) $tarjeta->lineas()->sum('consumidos'));
    }
}
