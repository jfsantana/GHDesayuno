<?php

namespace App\Http\Requests\Admin\Concerns;

trait NormalizaDecimales
{
    /** Acepta la coma como separador decimal (2,50 → 2.50). */
    protected function normalizarDecimal(string $campo): void
    {
        $valor = $this->input($campo);

        if (is_string($valor) && preg_match('/^\s*(\d+),(\d{1,2})\s*\z/', $valor, $partes)) {
            $this->merge([$campo => "{$partes[1]}.{$partes[2]}"]);
        }
    }
}
