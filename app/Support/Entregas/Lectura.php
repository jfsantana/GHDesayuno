<?php

namespace App\Support\Entregas;

use App\Models\Tarjeta;
use App\Support\Tarjetas\EstadoDelDia;

/**
 * Lo que ve el cajero al leer o entregar. Nunca lleva teléfono, correo ni montos (P2.4-10).
 * Desde la v0.1 (R21, Fase 4.5) sí lleva la reserva, la habitación y los nombres de los ocupantes.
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
        public readonly ?array $habitacion = null,
        public readonly bool $deLectura = false,
        // Fase 4.8: una fila por tipo de comida del ticket, con su horario y si se puede entregar ahora.
        public readonly array $comidas = [],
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
        $arreglo = [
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
                'adicionales' => $this->estado->adicionalesHoy,
            ] : null,
            'comidas' => $this->comidas,
        ];

        // Solo en la lectura: la entrega no vuelve a consultar el ICG (la pantalla conserva lo leído).
        if ($this->deLectura) {
            $arreglo['habitacion'] = $this->habitacion;
        }

        return $arreglo;
    }
}
