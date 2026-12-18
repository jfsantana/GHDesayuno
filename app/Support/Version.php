<?php

namespace App\Support;

use Throwable;

/**
 * Versión instalada que se muestra al pie del portal (P3.4-06).
 *
 * En el servidor sale del archivo VERSION que se escribe al armar el paquete
 * (docs/MIGRACION-PRODUCCION.md, Parte 2); allí no hay git. En desarrollo,
 * sin ese archivo, se lee la carpeta .git (la etiqueta del commit actual) una vez por proceso.
 */
final class Version
{
    private static ?string $memo = null;

    public static function actual(): string
    {
        return self::$memo ??= self::leer();
    }

    /** Solo para pruebas. */
    public static function olvidar(): void
    {
        self::$memo = null;
    }

    private static function leer(): string
    {
        $archivo = base_path('VERSION');

        if (is_file($archivo)) {
            $texto = trim((string) file_get_contents($archivo));

            if (preg_match('/^[\w.\-+]{1,60}$/', $texto)) {
                return $texto;
            }
        }

        return self::desdeGit(base_path('.git')) ?? 'sin versión';
    }

    /**
     * Lee la carpeta .git sin ejecutar git (Apache corre con otra cuenta y otro PATH):
     * la etiqueta que apunta al commit actual o, si no hay, "rama@commit".
     */
    private static function desdeGit(string $git): ?string
    {
        try {
            if (! is_file("{$git}/HEAD")) {
                return null;
            }

            $head = trim((string) file_get_contents("{$git}/HEAD"));
            $rama = str_starts_with($head, 'ref: ') ? substr($head, 5) : null;
            $refs = self::refs($git);
            $commit = $rama ? ($refs[$rama] ?? null) : $head;

            if (! $commit || ! preg_match('/^[0-9a-f]{40}$/', $commit)) {
                return null;
            }

            $etiquetas = [];
            foreach ($refs as $nombre => $sha) {
                if (str_starts_with($nombre, 'refs/tags/') && $sha === $commit) {
                    $etiquetas[] = substr($nombre, 10);
                }
            }
            sort($etiquetas, SORT_NATURAL);

            $texto = $etiquetas !== [] ? end($etiquetas) : basename((string) $rama).'@'.substr($commit, 0, 7);

            return preg_match('/^[\w.\-+@\/]{1,60}$/', $texto) ? $texto.' (desarrollo)' : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, string> referencia => commit (las etiquetas anotadas, ya resueltas a su commit) */
    private static function refs(string $git): array
    {
        $refs = [];

        if (is_file("{$git}/packed-refs")) {
            $anterior = null;
            foreach (file("{$git}/packed-refs", FILE_IGNORE_NEW_LINES) as $linea) {
                if (preg_match('/^\^([0-9a-f]{40})$/', $linea, $m) && $anterior) {
                    $refs[$anterior] = $m[1];
                } elseif (preg_match('/^([0-9a-f]{40}) (refs\/\S+)$/', $linea, $m)) {
                    $refs[$m[2]] = $m[1];
                    $anterior = $m[2];
                }
            }
        }

        foreach (['refs/heads', 'refs/tags'] as $carpeta) {
            if (! is_dir("{$git}/{$carpeta}")) {
                continue;
            }
            $iterador = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$git}/{$carpeta}", \FilesystemIterator::SKIP_DOTS));
            foreach ($iterador as $archivo) {
                $nombre = $carpeta.'/'.str_replace('\\', '/', substr($archivo->getPathname(), strlen("{$git}/{$carpeta}/")));
                $sha = trim((string) file_get_contents($archivo->getPathname()));
                $refs[$nombre] = self::resolverEtiqueta($git, $sha);
            }
        }

        return $refs;
    }

    /** Una etiqueta anotada guarda un objeto "tag": su commit está en el objeto comprimido. */
    private static function resolverEtiqueta(string $git, string $sha): string
    {
        $objeto = "{$git}/objects/".substr($sha, 0, 2).'/'.substr($sha, 2);

        if (is_file($objeto) && ($datos = @gzuncompress((string) file_get_contents($objeto))) !== false
            && str_starts_with($datos, 'tag ') && preg_match('/\x00object ([0-9a-f]{40})/', $datos, $m)) {
            return $m[1];
        }

        return $sha;
    }
}
