<?php

namespace App\Support;

use App\Models\Evento;
use App\Models\Tarjeta;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lotes de tarjetas vírgenes. No hay columna de lote: todas las tarjetas de un
 * lote comparten el mismo `created_at`, y cada lote recibe uno distinto.
 */
final class LoteTarjetas
{
    public const MAXIMO = 500;

    /** @return int Cantidad de tarjetas creadas. */
    public static function generar(Evento $evento, int $cantidad): int
    {
        // Si otro proceso insertara el mismo código a la vez, se reintenta con códigos nuevos.
        return retry(3, fn () => DB::transaction(function () use ($evento, $cantidad) {
            // Pone en fila los lotes simultáneos del mismo evento.
            Evento::whereKey($evento->id)->lockForUpdate()->first();

            $momento = now()->startOfSecond();
            $anterior = $evento->tarjetas()->max('created_at');

            if ($anterior && $momento->lte($anterior)) {
                $momento = Carbon::parse($anterior)->addSecond();
            }

            foreach (array_chunk(self::codigosNuevos($cantidad), 200) as $bloque) {
                Tarjeta::insert(array_map(fn (string $codigo) => [
                    'codigo' => $codigo,
                    'evento_id' => $evento->id,
                    'estado' => 'virgen',
                    'created_at' => $momento,
                    'updated_at' => $momento,
                ], $bloque));
            }

            return $cantidad;
        }), 0, fn ($error) => $error instanceof UniqueConstraintViolationException);
    }

    /** @return list<string> Códigos distintos entre sí y que no existen en ninguna iglesia. */
    private static function codigosNuevos(int $cantidad): array
    {
        $codigos = [];

        while (count($codigos) < $cantidad) {
            $candidatos = [];

            while (count($candidatos) < $cantidad - count($codigos)) {
                $codigo = self::codigoAleatorio();

                if (! isset($codigos[$codigo])) {
                    $candidatos[$codigo] = true;
                }
            }

            // PHP convierte en enteros las claves numéricas: se vuelven a texto para consultar.
            $existentes = Tarjeta::whereIn('codigo', array_map('strval', array_keys($candidatos)))->pluck('codigo')->all();

            $codigos += array_diff_key($candidatos, array_flip($existentes));
        }

        return array_map('strval', array_keys($codigos));
    }

    private static function codigoAleatorio(): string
    {
        $codigo = '';

        // random_int es impredecible: quien tenga una tarjeta no puede adivinar las demás.
        for ($i = 0; $i < Tarjeta::LARGO_CODIGO; $i++) {
            $codigo .= Tarjeta::ALFABETO[random_int(0, strlen(Tarjeta::ALFABETO) - 1)];
        }

        return $codigo;
    }
}
