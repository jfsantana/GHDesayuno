<?php

namespace App\Support\Instalacion;

/**
 * Quién puede usar /instalar (Fase 4.10).
 *
 * - instalar.ps1 escribe storage/instalacion/codigo.sha256 con el resumen del código de un solo uso
 *   e instalador.json con el usuario instalador (jsantana, pedido de Jesús) y el bcrypt de su clave.
 *   La clave nunca está en el repositorio.
 * - Para entrar hacen falta usuario, clave y código. Con 10 intentos fallidos se borra el código.
 * - Al terminar, la página crea storage/instalado.lock y borra el código y el instalador.
 * - Sin código o instalador, o con el bloqueo, /instalar responde 404.
 */
final class Acceso
{
    public function __construct(private readonly string $raiz) {}

    public function carpeta(): string
    {
        return $this->raiz.'/storage/instalacion';
    }

    public function archivoCodigo(): string
    {
        return $this->carpeta().'/codigo.sha256';
    }

    public function archivoInstalador(): string
    {
        return $this->carpeta().'/instalador.json';
    }

    public function archivoIntentos(): string
    {
        return $this->carpeta().'/intentos';
    }

    public function archivoBloqueo(): string
    {
        return $this->raiz.'/storage/instalado.lock';
    }

    public function archivoRutas(): string
    {
        return $this->carpeta().'/rutas.json';
    }

    public function bloqueada(): bool
    {
        return is_file($this->archivoBloqueo());
    }

    public function disponible(): bool
    {
        return ! $this->bloqueada() && is_file($this->archivoCodigo()) && is_file($this->archivoInstalador());
    }

    public const MAXIMO_INTENTOS = 10;

    /** Usuario, clave y código, todo junto: no se dice cuál de los tres falló. */
    public function credencialesValidas(string $usuario, string $clave, string $codigo): bool
    {
        if (! $this->disponible()) {
            return false;
        }

        $instalador = json_decode((string) file_get_contents($this->archivoInstalador()), true);
        $usuarioOk = is_array($instalador) && is_string($instalador['usuario'] ?? null)
            && hash_equals(strtolower($instalador['usuario']), strtolower(trim($usuario)));
        $claveOk = is_array($instalador) && is_string($instalador['hash'] ?? null)
            && password_verify($clave, $instalador['hash']);
        $codigoOk = $this->codigoValido($codigo);

        if ($usuarioOk && $claveOk && $codigoOk) {
            @unlink($this->archivoIntentos());

            return true;
        }

        $intentos = (int) @file_get_contents($this->archivoIntentos()) + 1;
        file_put_contents($this->archivoIntentos(), (string) $intentos);

        if ($intentos >= self::MAXIMO_INTENTOS) {
            // Demasiados intentos: hay que volver a correr instalar.ps1.
            @unlink($this->archivoCodigo());
            @unlink($this->archivoIntentos());
        }

        return false;
    }

    /** Lo hace instalar.ps1 (y las pruebas): solo el bcrypt de la clave. */
    public function guardarInstalador(string $usuario, string $clave): void
    {
        if (! is_dir($this->carpeta())) {
            mkdir($this->carpeta(), 0775, true);
        }

        file_put_contents($this->archivoInstalador(), json_encode(['usuario' => $usuario, 'hash' => password_hash($clave, PASSWORD_BCRYPT)]));
    }

    public function codigoValido(string $codigo): bool
    {
        if (! $this->disponible()) {
            return false;
        }

        $esperado = trim((string) file_get_contents($this->archivoCodigo()));
        $codigo = strtoupper(trim($codigo));

        return $esperado !== '' && hash_equals($esperado, hash('sha256', $codigo));
    }

    /** Lo usa instalar.ps1 (y las pruebas): guarda solo el resumen del código. */
    public function guardarCodigo(string $codigo): void
    {
        if (! is_dir($this->carpeta())) {
            mkdir($this->carpeta(), 0775, true);
        }

        file_put_contents($this->archivoCodigo(), hash('sha256', strtoupper(trim($codigo))));
    }

    public function bloquear(string $version): void
    {
        file_put_contents($this->archivoBloqueo(), 'Instalada '.date('Y-m-d H:i:s')." · {$version}\n");
        @unlink($this->archivoCodigo());
        @unlink($this->archivoInstalador());
        @unlink($this->archivoIntentos());
    }

    /**
     * Rutas de php.exe (consola) y sqlcmd que dejó instalar.ps1: la cuenta de Apache tiene otro PATH.
     *
     * @return array{php: ?string, sqlcmd: ?string}
     */
    public function rutas(): array
    {
        $datos = is_file($this->archivoRutas())
            ? json_decode((string) file_get_contents($this->archivoRutas()), true)
            : null;

        return [
            'php' => is_array($datos) && is_string($datos['php'] ?? null) ? $datos['php'] : null,
            'sqlcmd' => is_array($datos) && is_string($datos['sqlcmd'] ?? null) ? $datos['sqlcmd'] : null,
        ];
    }
}
