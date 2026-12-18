<?php

namespace App\Support\Entregas;

use App\Models\Tarjeta;
use App\Support\Tarjetas\EstadoDelDia;

/**
 * Lo que ve el cajero al leer o entregar. Nunca lleva número de reserva, teléfono, correo ni
 * montos (CLAUDE.md regla 7e, P2.4-10).
 */
final class Lectura
{
    public function __construct(
        public readonly ?string $motivo,
        public readonly string $mensaje,
        public readonly ?Tarjeta $tarjeta = null,
        public readonly ?EstadoDelDia $estado = null,
        public readonly int $entregados = 0,
        public readonly ?string $periodo = null,
    ) {}

    public function aceptada(): bool
    {
        return $this->motivo === null;
    }

    public function puedeEntregar(): bool
    {
        return $this->aceptada() && ($this->estado?->pendientesHoy ?? 0) > 0;
    }

    public function aArreglo(): array
    {
        return [
            'ok' => true,
            'resultado' => $this->motivo ?? 'ACEPTADO',
            'mensaje' => $this->mensaje,
            'puede_entregar' => $this->puedeEntregar(),
            'entregados' => $this->entregados,
            'periodo' => $this->periodo,
            'tarjeta' => $this->tarjeta ? [
                'codigo' => $this->tarjeta->codigo,
                'titular' => $this->tarjeta->titular(),
                'tipo' => $this->tarjeta->nombreTipo(),
                'estado' => $this->tarjeta->nombreEstado(),
                'vigencia' => $this->tarjeta->valido_desde->format('d/m/Y').' al '.$this->tarjeta->valido_hasta->format('d/m/Y'),
            ] : null,
            'hoy' => $this->estado ? [
                'tocan' => $this->estado->hoy,
                'entregados' => $this->estado->entregadosHoy,
                'quedan' => $this->estado->pendientesHoy,
                'ultima_lectura' => $this->estado->deFoto,
            ] : null,
        ];
    }
}
