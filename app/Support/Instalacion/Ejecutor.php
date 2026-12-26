<?php

namespace App\Support\Instalacion;

use Symfony\Component\Process\Process;

/**
 * Corre los comandos del asistente (php artisan y sqlcmd) en un proceso aparte (Fase 4.10).
 *
 * Las claves van por variables de entorno solo de ese proceso (DB_PASSWORD, SQLCMDPASSWORD),
 * nunca en la línea de comandos, que otros usuarios del servidor pueden ver.
 */
class Ejecutor
{
    /**
     * @param  list<string>  $comando
     * @param  array<string, string>  $entorno
     * @return array{ok: bool, salida: string}
     */
    public function correr(array $comando, string $carpeta, array $entorno = [], int $segundos = 300): array
    {
        $proceso = new Process($comando, $carpeta, $entorno + self::sinEntornoAjeno(), null, $segundos);

        try {
            $proceso->run();
        } catch (\Throwable $e) {
            return ['ok' => false, 'salida' => $e->getMessage()];
        }

        $salida = trim($proceso->getOutput()."\n".$proceso->getErrorOutput());

        return ['ok' => $proceso->isSuccessful(), 'salida' => $salida];
    }

    /**
     * El proceso hijo hereda el entorno de quien lo llama. Se le quitan las variables de la
     * aplicación (APP_, DB_, ICG_…) para que lea solo el .env de la carpeta que se instala.
     *
     * @return array<string, false>
     */
    private static function sinEntornoAjeno(): array
    {
        $quitar = [];

        foreach (array_keys(getenv()) as $variable) {
            if (preg_match('/^(APP|DB|MAIL|ICG|ADMIN|WHATSAPP|SESSION|CACHE|QUEUE|LOG|BCRYPT|FILESYSTEM|BROADCAST|REDIS|MEMCACHED|VITE)_/', $variable)) {
                $quitar[$variable] = false;
            }
        }

        foreach (array_keys($_ENV) as $variable) {
            if (preg_match('/^(APP|DB|MAIL|ICG|ADMIN|WHATSAPP|SESSION|CACHE|QUEUE|LOG|BCRYPT|FILESYSTEM|BROADCAST|REDIS|MEMCACHED|VITE)_/', $variable)) {
                $quitar[$variable] = false;
            }
        }

        return $quitar;
    }
}
