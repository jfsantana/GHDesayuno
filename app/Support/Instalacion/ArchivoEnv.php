<?php

namespace App\Support\Instalacion;

use RuntimeException;

/**
 * Escribe el .env del servidor a partir de .env.example (Fase 4.10).
 *
 * Si ya hay un .env, primero lo copia a .env.bak-<fecha>. Cambia solo las variables pedidas y
 * deja el resto de .env.example como está.
 */
final class ArchivoEnv
{
    public function __construct(private readonly string $raiz) {}

    public function ruta(): string
    {
        return $this->raiz.DIRECTORY_SEPARATOR.'.env';
    }

    public function existe(): bool
    {
        return is_file($this->ruta());
    }

    /**
     * @param  array<string, string|null>  $valores
     * @return string|null ruta de la copia del .env anterior, si había uno
     */
    public function escribirDesdeEjemplo(array $valores, ?string $fecha = null): ?string
    {
        $ejemplo = $this->raiz.DIRECTORY_SEPARATOR.'.env.example';

        if (! is_file($ejemplo)) {
            throw new RuntimeException('No está .env.example en la carpeta de la aplicación.');
        }

        $copia = null;

        if ($this->existe()) {
            $copia = $this->ruta().'.bak-'.($fecha ?? date('Ymd-His'));

            if (! copy($this->ruta(), $copia)) {
                throw new RuntimeException('No se pudo guardar la copia del .env anterior.');
            }
        }

        $this->guardar(self::aplicar((string) file_get_contents($ejemplo), $valores));

        return $copia;
    }

    /** @param array<string, string|null> $valores */
    public function cambiar(array $valores): void
    {
        $this->guardar(self::aplicar((string) file_get_contents($this->ruta()), $valores));
    }

    public function quitar(string $variable): void
    {
        $this->cambiar([$variable => '']);
    }

    public function leer(string $variable): ?string
    {
        if (! $this->existe()) {
            return null;
        }

        foreach (preg_split('/\R/', (string) file_get_contents($this->ruta())) as $linea) {
            if (preg_match('/^\s*'.preg_quote($variable, '/').'\s*=(.*)$/', $linea, $m)) {
                return self::sinComillas(trim($m[1]));
            }
        }

        return null;
    }

    /**
     * Cambia o agrega cada variable. Las que no estaban en el texto se agregan al final.
     *
     * @param  array<string, string|null>  $valores
     */
    public static function aplicar(string $texto, array $valores): string
    {
        $lineas = preg_split('/\R/', $texto);

        foreach ($valores as $variable => $valor) {
            if (! preg_match('/^[A-Z][A-Z0-9_]*$/', $variable)) {
                throw new RuntimeException("Nombre de variable no válido: {$variable}");
            }

            $nueva = $variable.'='.self::comoValor((string) $valor);
            $encontrada = false;

            foreach ($lineas as $i => $linea) {
                if (preg_match('/^\s*#?\s*'.preg_quote($variable, '/').'\s*=/', $linea)) {
                    $lineas[$i] = $nueva;
                    $encontrada = true;
                    break;
                }
            }

            if (! $encontrada) {
                $lineas[] = $nueva;
            }
        }

        return rtrim(implode("\n", $lineas))."\n";
    }

    public static function comoValor(string $valor): string
    {
        if ($valor === '') {
            return '';
        }

        if (preg_match('/[\r\n]/', $valor)) {
            throw new RuntimeException('Un valor del .env no puede tener saltos de línea.');
        }

        // Entre comillas dobles si tiene espacios o caracteres que el .env interpreta.
        if (preg_match('/[\s#"\'\\\\$=]/', $valor)) {
            return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $valor).'"';
        }

        return $valor;
    }

    private static function sinComillas(string $valor): string
    {
        if (strlen($valor) >= 2 && $valor[0] === '"' && str_ends_with($valor, '"')) {
            return str_replace(['\\"', '\\$', '\\\\'], ['"', '$', '\\'], substr($valor, 1, -1));
        }

        return $valor;
    }

    private function guardar(string $texto): void
    {
        $temporal = $this->ruta().'.tmp';

        if (file_put_contents($temporal, $texto) === false || ! rename($temporal, $this->ruta())) {
            @unlink($temporal);

            throw new RuntimeException('No se pudo escribir el .env: revisa que la cuenta de Apache pueda escribir en la carpeta de la aplicación.');
        }
    }
}
