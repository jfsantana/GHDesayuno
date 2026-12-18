<?php

namespace App\Support\Icg;

/** Artículo del ICG para elegir el de una comida (V0.1 Fase 4.7). Un régimen viene marcado, con las comidas que incluye (4.8). */
final class ArticuloIcg
{
    public function __construct(
        public readonly string $codigo,
        public readonly ?string $descripcion,
        public readonly bool $esRegimen = false,
        public readonly bool $conDesayuno = false,
        public readonly bool $conAlmuerzo = false,
        public readonly bool $conCena = false,
    ) {}

    /** El régimen incluye ese tipo de comida (Fase 4.8). */
    public function incluye(string $tipo): bool
    {
        return match ($tipo) {
            'DESAYUNO' => $this->conDesayuno,
            'ALMUERZO' => $this->conAlmuerzo,
            'CENA' => $this->conCena,
            default => false,
        };
    }

    /** "2660 · Desayuno Inc (régimen con desayuno)", "2700 · Pensión completa (régimen con desayuno, almuerzo y cena)" */
    public function etiqueta(): string
    {
        $comidas = array_keys(array_filter(['desayuno' => $this->conDesayuno, 'almuerzo' => $this->conAlmuerzo, 'cena' => $this->conCena]));
        $lista = count($comidas) > 1 ? implode(', ', array_slice($comidas, 0, -1)).' y '.end($comidas) : ($comidas[0] ?? null);
        $tipo = $this->esRegimen ? ($lista ? " (régimen con {$lista})" : ' (régimen sin comidas)') : '';

        return $this->codigo.' · '.($this->descripcion ?? 'Sin descripción').$tipo;
    }

    public function aArreglo(): array
    {
        return [
            'codigo' => $this->codigo, 'descripcion' => $this->descripcion, 'es_regimen' => $this->esRegimen,
            'con_desayuno' => $this->conDesayuno, 'con_almuerzo' => $this->conAlmuerzo, 'con_cena' => $this->conCena,
            'etiqueta' => $this->etiqueta(),
        ];
    }
}
