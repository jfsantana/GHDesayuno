<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Una regla de negocio impide la operación. No se guarda nada y la pantalla
 * recibe el motivo (para saber qué hacer) y un mensaje para la persona.
 */
class OperacionRechazada extends Exception
{
    public function __construct(
        public readonly string $motivo,
        string $mensaje,
        public readonly array $datos = [],
    ) {
        parent::__construct($mensaje);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'motivo' => $this->motivo,
            'mensaje' => $this->getMessage(),
            ...$this->datos,
        ], 422);
    }

    /** Es parte del uso normal: no se registra como error. */
    public function report(): bool
    {
        return true;
    }
}
