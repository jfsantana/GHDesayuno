<?php

namespace App\Support\Icg;

/** Artículo del ICG para elegir el de una comida (V0.1 Fase 4.7). Un régimen viene marcado, con si incluye desayuno. */
final class ArticuloIcg
{
    public function __construct(
        public readonly string $codigo,
        public readonly ?string $descripcion,
        public readonly bool $esRegimen = false,
        public readonly bool $conDesayuno = false,
    ) {}

    /** "2660 · Desayuno Inc (régimen con desayuno)" */
    public function etiqueta(): string
    {
        $tipo = $this->esRegimen ? ($this->conDesayuno ? ' (régimen con desayuno)' : ' (régimen sin desayuno)') : '';

        return $this->codigo.' · '.($this->descripcion ?? 'Sin descripción').$tipo;
    }

    public function aArreglo(): array
    {
        return ['codigo' => $this->codigo, 'descripcion' => $this->descripcion, 'es_regimen' => $this->esRegimen, 'con_desayuno' => $this->conDesayuno, 'etiqueta' => $this->etiqueta()];
    }
}
