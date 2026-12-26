<?php

namespace App\Support\Instalacion;

use PDO;
use RuntimeException;

/**
 * Lo del ICG que hace el asistente (Fase 4.10, MIGRACION-PRODUCCION Parte 5):
 * base puente, login de la aplicación y los scripts de database/icg.
 *
 * La cuenta administradora del SQL Server se usa solo mientras corre cada paso: no se guarda.
 */
class Icg
{
    /**
     * @param  array{servidor: string, puerto: string, usuario: ?string, clave: ?string, confiar: bool}  $conexion
     *                                                                                                              usuario null = autenticación de Windows
     */
    public function __construct(
        private readonly array $conexion,
        private readonly Ejecutor $ejecutor,
        private readonly ?string $sqlcmd,
    ) {}

    public static function nombreValido(string $nombre): bool
    {
        return (bool) preg_match('/^[A-Za-z][A-Za-z0-9_]{1,63}$/', $nombre);
    }

    public function servidor(): string
    {
        return $this->conexion['servidor'].($this->conexion['puerto'] !== '' ? ','.$this->conexion['puerto'] : '');
    }

    public function conectar(string $base = 'master', ?string $usuario = null, ?string $clave = null): PDO
    {
        $usuario ??= $this->conexion['usuario'];
        $clave ??= $this->conexion['clave'];

        $dsn = 'sqlsrv:Server='.$this->servidor().';Database='.$base.';LoginTimeout=10;Encrypt=yes'
            .($this->conexion['confiar'] ? ';TrustServerCertificate=1' : '');

        return new PDO($dsn, $usuario, $clave, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** @return list<string> lo que falta: base del ICG, o ya existen la puente o el login */
    public function revisar(string $baseIcg, string $puente, string $lectura): array
    {
        foreach ([$baseIcg, $puente, $lectura] as $nombre) {
            if (! self::nombreValido($nombre)) {
                throw new RuntimeException("Nombre no válido: {$nombre}. Usa letras, números y _.");
            }
        }

        $pdo = $this->conectar();
        $problemas = [];

        if (! $this->existeBase($pdo, $baseIcg)) {
            $problemas[] = "No existe la base del ICG {$baseIcg} en {$this->servidor()}.";
        }

        if ($this->existeBase($pdo, $puente)) {
            $problemas[] = "La base puente {$puente} ya existe. El asistente solo instala en limpio: elige otro nombre o retírala antes (database/icg/99_retirar.sql).";
        }

        $consulta = $pdo->prepare('SELECT COUNT(*) FROM sys.server_principals WHERE name = ?');
        $consulta->execute([$lectura]);

        if ((int) $consulta->fetchColumn() > 0) {
            $problemas[] = "El login {$lectura} ya existe en el SQL Server: elige otro nombre o retíralo antes.";
        }

        return $problemas;
    }

    public function crearPuenteYLogin(string $puente, string $lectura, string $clave): void
    {
        $pdo = $this->conectar();
        $pdo->exec("CREATE DATABASE [{$puente}]");
        $pdo->exec("CREATE LOGIN [{$lectura}] WITH PASSWORD = ".$pdo->quote($clave).", CHECK_POLICY = ON, DEFAULT_DATABASE = [{$puente}]");

        $enPuente = $this->conectar($puente);
        $enPuente->exec("CREATE USER [{$lectura}] FOR LOGIN [{$lectura}]");
    }

    /**
     * Corre un script de database/icg con sqlcmd.
     *
     * @return array{ok: bool, salida: string}
     */
    public function correrScript(string $archivo, string $baseIcg, string $puente, string $lectura, string $carpeta): array
    {
        if (! $this->sqlcmd) {
            return ['ok' => false, 'salida' => 'No se encontró sqlcmd. Vuelve a correr instalar.ps1: él anota dónde está.'];
        }

        $comando = [$this->sqlcmd, '-S', $this->servidor(), '-b'];
        $entorno = [];

        if ($this->conexion['usuario'] === null) {
            $comando[] = '-E';
        } else {
            array_push($comando, '-U', $this->conexion['usuario']);
            $entorno['SQLCMDPASSWORD'] = (string) $this->conexion['clave'];
        }

        if ($this->conexion['confiar']) {
            $comando[] = '-C';
        }

        array_push($comando, '-v', "ICG_BASE={$baseIcg}", "PUENTE={$puente}", "LECTURA={$lectura}", '-i', $archivo);

        return $this->ejecutor->correr($comando, $carpeta, $entorno, 600);
    }

    /** @return list<array{fecha: string, cotizacion: string}> */
    public function cotizaciones(string $baseIcg, int $moneda): array
    {
        $consulta = $this->conectar($baseIcg)->prepare('SELECT TOP 3 CONVERT(VARCHAR(10), FECHA, 23) AS fecha, CONVERT(VARCHAR(40), COTIZACION) AS cotizacion FROM dbo.COTIZACIONES WHERE CODMONEDA = ? ORDER BY FECHA DESC');
        $consulta->execute([$moneda]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /** La cuenta de la aplicación no debe poder leer el ICG directo: solo por los procedimientos. */
    public function lecturaLeeIcgDirecto(string $puente, string $lectura, string $clave, string $baseIcg): bool
    {
        // Si la cuenta ni siquiera entra, conectar() lanza la excepción: eso no es "no lee", es otra falla.
        $pdo = $this->conectar($puente, $lectura, $clave);

        try {
            $pdo->query("SELECT TOP 1 1 FROM [{$baseIcg}].dbo.HRESERVAS")->fetchAll();

            return true;
        } catch (\PDOException) {
            return false;
        }
    }

    private function existeBase(PDO $pdo, string $base): bool
    {
        $consulta = $pdo->prepare('SELECT COUNT(*) FROM sys.databases WHERE name = ?');
        $consulta->execute([$base]);

        return (int) $consulta->fetchColumn() > 0;
    }
}
