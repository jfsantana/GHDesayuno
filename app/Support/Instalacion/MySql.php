<?php

namespace App\Support\Instalacion;

use PDO;
use RuntimeException;

/**
 * Base MySQL de la aplicación y sus dos cuentas (Fase 4.10, MIGRACION-PRODUCCION Parte 4).
 *
 * - La dueña migra y da los permisos de la aplicación; por eso tiene GRANT OPTION sobre su base.
 * - La de la aplicación lee y escribe todas las tablas; en `auditoria` solo lee y agrega (regla 12).
 */
class MySql
{
    public function __construct(private readonly PDO $pdo) {}

    public static function conectar(string $host, string $puerto, string $usuario, string $clave, ?string $base = null): self
    {
        $dsn = 'mysql:host='.$host.';port='.($puerto !== '' ? $puerto : '3306').';charset=utf8mb4'
            .($base ? ';dbname='.$base : '');

        return new self(new PDO($dsn, $usuario, $clave, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 10,
        ]));
    }

    public static function nombreValido(string $nombre): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9_]{2,31}$/', $nombre);
    }

    public function baseExiste(string $base): bool
    {
        $consulta = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = ?');
        $consulta->execute([$base]);

        return (int) $consulta->fetchColumn() > 0;
    }

    public function usuarioExiste(string $usuario, string $desde): bool
    {
        $consulta = $this->pdo->prepare('SELECT COUNT(*) FROM mysql.user WHERE user = ? AND host = ?');
        $consulta->execute([$usuario, $desde]);

        return (int) $consulta->fetchColumn() > 0;
    }

    /**
     * Crea la base y las dos cuentas. Se detiene, sin crear nada, si alguna ya existe.
     */
    public function crear(string $base, string $dueno, string $claveDueno, string $app, string $claveApp, string $desde = 'localhost'): void
    {
        foreach ([$base, $dueno, $app] as $nombre) {
            if (! self::nombreValido($nombre)) {
                throw new RuntimeException("Nombre no válido: {$nombre}. Usa minúsculas, números y _ (de 3 a 32).");
            }
        }

        if ($dueno === $app) {
            throw new RuntimeException('La cuenta dueña y la de la aplicación deben ser distintas.');
        }

        if ($this->baseExiste($base)) {
            throw new RuntimeException("La base {$base} ya existe. El asistente solo instala en limpio: elige otro nombre o retírala antes.");
        }

        foreach ([$dueno, $app] as $usuario) {
            if ($this->usuarioExiste($usuario, $desde)) {
                throw new RuntimeException("La cuenta {$usuario}@{$desde} ya existe en MySQL: elige otro nombre o retírala antes.");
            }
        }

        $this->pdo->exec("CREATE DATABASE `{$base}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->pdo->exec("CREATE USER '{$dueno}'@'{$desde}' IDENTIFIED BY ".$this->pdo->quote($claveDueno));
        $this->pdo->exec("GRANT ALL PRIVILEGES ON `{$base}`.* TO '{$dueno}'@'{$desde}' WITH GRANT OPTION");
        $this->pdo->exec("CREATE USER '{$app}'@'{$desde}' IDENTIFIED BY ".$this->pdo->quote($claveApp));
    }

    /**
     * Con la cuenta dueña, después de migrar: los permisos tabla por tabla (MIGRACION 6.4).
     *
     * @return int tablas con permiso
     */
    public function darPermisosApp(string $base, string $app, string $desde = 'localhost'): int
    {
        $consulta = $this->pdo->prepare("SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE'");
        $consulta->execute([$base]);
        $tablas = $consulta->fetchAll(PDO::FETCH_COLUMN);

        foreach ($tablas as $tabla) {
            $permisos = $tabla === 'auditoria' ? 'SELECT, INSERT' : 'SELECT, INSERT, UPDATE, DELETE';
            $this->pdo->exec("GRANT {$permisos} ON `{$base}`.`".str_replace('`', '', $tabla)."` TO '{$app}'@'{$desde}'");
        }

        return count($tablas);
    }

    /** Prueba de la regla 12: la cuenta de la aplicación no puede borrar la auditoría. */
    public function puedeBorrarAuditoria(): bool
    {
        try {
            $this->pdo->exec('DELETE FROM auditoria WHERE 1 = 0');

            return true;
        } catch (\PDOException) {
            return false;
        }
    }
}
