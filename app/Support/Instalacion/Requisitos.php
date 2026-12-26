<?php

namespace App\Support\Instalacion;

/**
 * Requisitos que revisa el paso 1 de /instalar con el PHP de Apache (Fase 4.10, MIGRACION Parte 3).
 * instalar.ps1 revisa los mismos desde la consola, más los de Windows (servicios, ODBC, zona horaria).
 */
final class Requisitos
{
    public const EXTENSIONES = ['bcmath', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'zip', 'sqlsrv', 'pdo_sqlsrv'];

    /**
     * @param  array{php: ?string, sqlcmd: ?string}  $rutas
     * @return list<array{nombre: string, ok: bool, detalle: string}>
     */
    public static function revisar(string $raiz, array $rutas): array
    {
        $lista = [];

        $lista[] = self::item(
            'PHP 8.3 de 64 bits',
            version_compare(PHP_VERSION, '8.3.0', '>=') && PHP_INT_SIZE === 8,
            'Encontrado: PHP '.PHP_VERSION.' de '.(PHP_INT_SIZE * 8).' bits.'
        );

        foreach (self::EXTENSIONES as $extension) {
            $lista[] = self::item(
                "Extensión {$extension}",
                extension_loaded($extension),
                extension_loaded($extension) ? 'Activa.' : 'Falta en el php.ini de Apache (en Wamp: phpForApache.ini). Actívala y reinicia Apache.'
            );
        }

        $memoria = self::bytes((string) ini_get('memory_limit'));
        $lista[] = self::item(
            'memory_limit de 512M o más',
            $memoria === -1 || $memoria >= 512 * 1024 * 1024,
            'Encontrado: '.ini_get('memory_limit').'. Los PDF de los reportes lo necesitan.'
        );

        foreach (['storage', 'bootstrap/cache', '.'] as $carpeta) {
            $ruta = $raiz.'/'.$carpeta;
            $nombre = $carpeta === '.' ? 'la carpeta de la aplicación (para el .env)' : $carpeta;
            $lista[] = self::item(
                "Apache puede escribir en {$nombre}",
                is_dir($ruta) && is_writable($ruta),
                is_writable($ruta) ? 'Sí.' : 'Da permiso de escritura a la cuenta de Windows que corre Apache.'
            );
        }

        $lista[] = self::item(
            'Archivos compilados (public/build)',
            is_file($raiz.'/public/build/manifest.json'),
            is_file($raiz.'/public/build/manifest.json') ? 'Están.' : 'Faltan: corre instalar.ps1 (hace npm run build).'
        );

        $version = is_file($raiz.'/VERSION') ? trim((string) file_get_contents($raiz.'/VERSION')) : '';
        $lista[] = self::item('Archivo VERSION', $version !== '', $version !== '' ? "Etiqueta: {$version}." : 'Falta: lo escribe instalar.ps1.');

        $lista[] = self::item(
            'PHP de consola',
            $rutas['php'] !== null && is_file($rutas['php']),
            $rutas['php'] ?? 'No lo anotó instalar.ps1: vuelve a correrlo.'
        );

        $lista[] = self::item(
            'sqlcmd',
            $rutas['sqlcmd'] !== null && is_file($rutas['sqlcmd']),
            $rutas['sqlcmd'] ?? 'No lo anotó instalar.ps1: instala las herramientas de SQL Server y vuelve a correrlo.'
        );

        return $lista;
    }

    /** @param list<array{ok: bool}> $lista */
    public static function todosBien(array $lista): bool
    {
        foreach ($lista as $item) {
            if (! $item['ok']) {
                return false;
            }
        }

        return true;
    }

    public static function bytes(string $valor): int
    {
        $valor = trim($valor);

        if ($valor === '-1') {
            return -1;
        }

        $numero = (int) $valor;

        return match (strtoupper(substr($valor, -1))) {
            'G' => $numero * 1024 ** 3,
            'M' => $numero * 1024 ** 2,
            'K' => $numero * 1024,
            default => $numero,
        };
    }

    /** @return array{nombre: string, ok: bool, detalle: string} */
    private static function item(string $nombre, bool $ok, string $detalle): array
    {
        return ['nombre' => $nombre, 'ok' => $ok, 'detalle' => $detalle];
    }
}
