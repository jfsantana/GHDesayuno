<?php

namespace App\Support\Tarjetas;

use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Auditoria\Auditor;
use Illuminate\Support\Facades\DB;

/**
 * Anulación de tarjetas (CLAUDE.md, estados de la tarjeta):
 * recepción la solicita con motivo y el administrador aprueba o rechaza; si la reserva se anula
 * en el ICG, el proceso la anula solo. Lo consumido se mantiene siempre.
 */
class Anulacion
{
    public const MOTIVO_ICG = 'Reserva cancelada en el ICG';

    public function solicitar(Tarjeta $tarjeta, string $motivo, User $usuario): void
    {
        $this->cambiar($tarjeta, [Tarjeta::ACTIVA], 'Solo se puede pedir la anulación de una tarjeta activa.', function (Tarjeta $t) use ($motivo, $usuario) {
            $t->update([
                'estado' => Tarjeta::ANULACION_SOLICITADA, 'motivo_anulacion' => trim($motivo),
                'anulacion_solicitada_por' => $usuario->id, 'anulacion_solicitada_en' => now(),
            ]);
            Auditor::registrar('ANULACION_SOLICITADA', $t, despues: ['codigo' => $t->codigo, 'motivo' => trim($motivo)], usuarioId: $usuario->id);
        });
    }

    public function aprobar(Tarjeta $tarjeta, User $usuario): void
    {
        $this->cambiar($tarjeta, [Tarjeta::ANULACION_SOLICITADA], 'La tarjeta no tiene una anulación pendiente.', function (Tarjeta $t) use ($usuario) {
            $t->update(['estado' => Tarjeta::ANULADA, 'anulada_por' => $usuario->id, 'anulada_en' => now()]);
            Auditor::registrar('ANULACION_APROBADA', $t, despues: ['codigo' => $t->codigo, 'motivo' => $t->motivo_anulacion], usuarioId: $usuario->id);
        });
    }

    /** El gerente anula directo un ticket manual, con motivo (Jesús, 2026-12-17: él es quien aprueba). */
    public function anularDirecto(Tarjeta $tarjeta, string $motivo, User $usuario): void
    {
        $this->cambiar($tarjeta, Tarjeta::ESTADOS_ACTIVOS, 'Solo se anula un ticket activo.', function (Tarjeta $t) use ($motivo, $usuario) {
            $t->update([
                'estado' => Tarjeta::ANULADA, 'motivo_anulacion' => trim($motivo), 'anulacion_solicitada_por' => $usuario->id,
                'anulacion_solicitada_en' => now(), 'anulada_por' => $usuario->id, 'anulada_en' => now(),
            ]);
            Auditor::registrar('TICKET_MANUAL_ANULADO', $t, despues: ['codigo' => $t->codigo, 'motivo' => trim($motivo)], usuarioId: $usuario->id);
        });
    }

    public function rechazar(Tarjeta $tarjeta, User $usuario): void
    {
        $this->cambiar($tarjeta, [Tarjeta::ANULACION_SOLICITADA], 'La tarjeta no tiene una anulación pendiente.', function (Tarjeta $t) use ($usuario) {
            $antes = ['motivo' => $t->motivo_anulacion, 'solicitada_por' => $t->anulacion_solicitada_por];
            $t->update(['estado' => Tarjeta::ACTIVA, 'motivo_anulacion' => null, 'anulacion_solicitada_por' => null, 'anulacion_solicitada_en' => null]);
            Auditor::registrar('ANULACION_RECHAZADA', $t, antes: $antes, despues: ['codigo' => $t->codigo], usuarioId: $usuario->id);
        });
    }

    /** La reserva se anuló en el ICG: sin solicitud ni aprobación, usuario sistema (regla 7c). */
    public function porIcg(Tarjeta $tarjeta): void
    {
        $this->cambiar($tarjeta, Tarjeta::ESTADOS_ACTIVOS, null, function (Tarjeta $t) {
            $t->update(['estado' => Tarjeta::ANULADA, 'motivo_anulacion' => self::MOTIVO_ICG, 'anulada_por' => null, 'anulada_en' => now()]);
            $t->reserva?->update(['alerta_cancelacion_en' => now()]);
            Auditor::registrar('TARJETA_ANULADA_POR_ICG', $t, despues: ['codigo' => $t->codigo, 'motivo' => self::MOTIVO_ICG], usuarioId: null);
        });
    }

    /** Terminó la estadía (todas las habitaciones con check-out y ya pasó el día de salida). */
    /** @param  int|null  $noConsumidos  desayunos que le tocaban en la estadía y no usó (DECISIONES §2.23). */
    public function vencer(Tarjeta $tarjeta, ?int $noConsumidos = null): void
    {
        $this->cambiar($tarjeta, Tarjeta::ESTADOS_ACTIVOS, null, function (Tarjeta $t) use ($noConsumidos) {
            $t->update(['estado' => Tarjeta::VENCIDA, 'vencida_en' => now(), 'desayunos_no_consumidos' => $noConsumidos]);
            Auditor::registrar('TARJETA_VENCIDA', $t, despues: ['codigo' => $t->codigo, 'no_consumidos' => $noConsumidos], usuarioId: null);
        });
    }

    /** Cambia el estado con la fila bloqueada, para que dos acciones a la vez no se pisen. */
    private function cambiar(Tarjeta $tarjeta, array $desde, ?string $error, callable $cambio): void
    {
        DB::transaction(function () use ($tarjeta, $desde, $error, $cambio) {
            $fila = Tarjeta::whereKey($tarjeta->id)->lockForUpdate()->firstOrFail();

            if (! in_array($fila->estado, $desde, true)) {
                if ($error !== null) {
                    throw new NoSePuedeEmitir($error);
                }

                return;
            }

            $cambio($fila);
            $tarjeta->setRawAttributes($fila->getAttributes(), true);
        });
    }
}
