<?php

namespace App\Support\Auditoria;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Altas y cambios de la configuración del hotel (hotel, restaurantes, comidas y costos).
 * Acción: <ENTIDAD>_ALTA o <ENTIDAD>_CAMBIO, p. ej. RESTAURANTES_ALTA.
 */
final class AuditarModelo
{
    private const IGNORADOS = ['created_at', 'updated_at', 'codigo_abierto', 'abierto'];

    public function created(Model $modelo): void
    {
        Auditor::registrar($this->accion($modelo, 'ALTA'), $modelo,
            despues: collect($modelo->attributesToArray())->except([...self::IGNORADOS, 'id'])->all());
    }

    public function updated(Model $modelo): void
    {
        $cambios = collect($modelo->getChanges())->except(self::IGNORADOS)->all();

        if ($cambios === []) {
            return;
        }

        Auditor::registrar($this->accion($modelo, 'CAMBIO'), $modelo,
            antes: collect($modelo->getOriginal())->only(array_keys($cambios))->all(),
            despues: $cambios);
    }

    public function deleted(Model $modelo): void
    {
        Auditor::registrar($this->accion($modelo, 'BAJA'), $modelo,
            antes: collect($modelo->attributesToArray())->except([...self::IGNORADOS, 'id'])->all());
    }

    private function accion(Model $modelo, string $tipo): string
    {
        return Str::upper($modelo->getTable()).'_'.$tipo;
    }
}
