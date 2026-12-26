<?php

namespace App\Support\Instalacion;

/**
 * Informe de la instalación en storage/logs/instalacion-<fecha>.md (Fase 4.10).
 * Nunca lleva claves: antes de escribir, cambia cada clave conocida por "••••".
 */
final class Informe
{
    /** @param list<string> $secretos */
    public function __construct(
        private readonly string $archivo,
        private readonly array $secretos = [],
    ) {}

    public static function para(string $raiz, string $fecha): string
    {
        return $raiz.'/storage/logs/instalacion-'.$fecha.'.md';
    }

    public function anotar(string $titulo, array $lineas): void
    {
        $carpeta = dirname($this->archivo);

        if (! is_dir($carpeta)) {
            mkdir($carpeta, 0775, true);
        }

        $texto = "\n## ".$titulo.' · '.date('Y-m-d H:i:s')."\n\n";

        foreach ($lineas as $linea) {
            $texto .= '- '.str_replace(["\r", "\n"], ' ', (string) $linea)."\n";
        }

        file_put_contents($this->archivo, $this->limpiar($texto), FILE_APPEND);
    }

    public function limpiar(string $texto): string
    {
        foreach ($this->secretos as $secreto) {
            if (is_string($secreto) && strlen($secreto) >= 4) {
                $texto = str_replace($secreto, '••••', $texto);
            }
        }

        return $texto;
    }
}
