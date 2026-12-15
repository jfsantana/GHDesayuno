<?php

namespace App\Support\Reportes;

use App\Mail\ReportesDeCierre;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Support\Auditoria\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Cierre automático (CLAUDE.md regla 2): a las 00:00 del día 1 cierra el mes anterior y, si el servidor
 * estuvo apagado, todos los atrasados. Nadie cierra a mano. Crea el periodo en curso, genera los
 * reportes y se los envía al gerente.
 */
class CierrePeriodos
{
    public function __construct(private readonly GeneradorReportes $generador) {}

    /** @return list<string> códigos cerrados en esta vuelta */
    public function correr(): array
    {
        $hotel = Hotel::actual();

        if (! $hotel) {
            return [];
        }

        $hoy = now()->timezone(config('app.timezone'));
        $actual = Periodo::actual($hotel);
        $cerrados = [];

        $atrasados = Periodo::where('hotel_id', $hotel->id)->where('estado', Periodo::ABIERTO)
            ->where(fn ($q) => $q->where('anio', '<', $hoy->year)->orWhere(fn ($q) => $q->where('anio', $hoy->year)->where('mes', '<', $hoy->month)))
            ->orderBy('anio')->orderBy('mes')->get();

        foreach ($atrasados as $periodo) {
            $cerro = DB::transaction(function () use ($periodo) {
                $fila = Periodo::whereKey($periodo->id)->lockForUpdate()->first();

                if ($fila->estaCerrado()) {
                    return false;
                }

                $fila->update(['estado' => Periodo::CERRADO, 'cerrado_en' => now()]);
                Auditor::registrar('PERIODO_CERRADO', $fila, despues: ['codigo' => $fila->codigo], usuarioId: null);

                return true;
            });

            if (! $cerro) {
                continue;
            }

            $periodo->refresh();
            $cortes = $this->generador->generar($periodo);
            $this->enviar($hotel, $periodo, $cortes);
            $cerrados[] = $periodo->codigo;
        }

        return $cerrados;
    }

    private function enviar(Hotel $hotel, Periodo $periodo, $cortes): void
    {
        if (! $hotel->correo_gerente) {
            Log::warning("Cierre {$periodo->codigo}: el hotel no tiene correo del gerente; los reportes quedan para descargar.");
            Auditor::registrar('REPORTES_SIN_CORREO', $periodo, despues: ['codigo' => $periodo->codigo], usuarioId: null);

            return;
        }

        try {
            Mail::to($hotel->correo_gerente)->send(new ReportesDeCierre($hotel, $periodo, $cortes));
            Auditor::registrar('REPORTES_ENVIADOS', $periodo, despues: ['codigo' => $periodo->codigo], usuarioId: null);
        } catch (Throwable $e) {
            // El cierre ya quedó hecho: el correo no lo deshace. Los reportes se descargan desde el sistema.
            Log::error("Cierre {$periodo->codigo}: no se pudo enviar el correo al gerente: {$e->getMessage()}");
            Auditor::registrar('REPORTES_CORREO_FALLIDO', $periodo, despues: ['codigo' => $periodo->codigo], usuarioId: null);
        }
    }
}
