<?php

namespace App\Support\Derechos;

use App\Models\Derecho;
use App\Support\Icg\AdicionalIcg;
use App\Support\Icg\LineaReservaIcg;
use App\Support\Icg\NocheIcg;
use App\Support\Icg\ReservaIcg;

/**
 * Desayunos por habitación y día (V0.1 R1 a R4, Jesús 2026-12-17). Solo calcula: no lee ni guarda nada.
 *
 * - Régimen: cada noche cuyo régimen incluye desayuno da, para la mañana siguiente, un desayuno por adulto
 *   y por niño (y por bebé si el hotel lo activa). Vale solo ese día. Así el día del check-in no hay desayuno
 *   de régimen y el día de salida sí. El ICG trae también la fila del día de salida: no es una noche y se descarta.
 * - Adicional: cada cargo de un artículo de desayuno da sus unidades, que valen desde el día del cargo hasta
 *   la salida y no se pierden. Un cargo anterior a la entrada vale desde la entrada; uno posterior a la salida, no vale.
 * - Sin derechos: cabecera anulada o en no show, y habitaciones anuladas o en no show.
 * - Comida (Fase 4.7): cada desayuno es de la comida cuyo artículo del ICG es el del régimen de esa noche o
 *   el del cargo. Si ese artículo no es de ninguna comida, no da desayunos (Jesús, 2026-12-18): un régimen con
 *   desayuno sin comida queda con 0 y marcado "sin_comida" para avisar en el tablero.
 */
final class CalculoDerechos
{
    /**
     * @param  list<NocheIcg>  $noches
     * @param  list<AdicionalIcg>  $adicionales
     * @param  array<string, int>  $productos  Código de artículo del ICG => id de la comida (Comidas → Artículo del ICG)
     * @return list<array{linea: int, habitacion: int, estado: int, entrada: string, salida: string, derechos: list<array<string, mixed>>}>
     */
    public function calcular(ReservaIcg $reserva, array $noches, array $adicionales, bool $bebesDesayunan, array $productos = []): array
    {
        $habitaciones = [];

        foreach ($reserva->lineas as $linea) {
            $habitaciones[] = [
                'linea' => $linea->linea,
                'habitacion' => $linea->habitacion,
                'estado' => $linea->estado,
                'entrada' => $linea->entrada->toDateString(),
                'salida' => $linea->salida->toDateString(),
                'derechos' => $this->daDerechos($reserva, $linea)
                    ? [...$this->regimen($linea, $noches, $bebesDesayunan, $productos), ...$this->adicionales($linea, $adicionales, $productos)]
                    : [],
            ];
        }

        return $habitaciones;
    }

    private function daDerechos(ReservaIcg $reserva, LineaReservaIcg $linea): bool
    {
        return ! $reserva->cabeceraAnulada() && ! $linea->anuladaONoShow();
    }

    /** @param  list<NocheIcg>  $noches */
    private function regimen(LineaReservaIcg $linea, array $noches, bool $bebesDesayunan, array $productos): array
    {
        $filas = [];

        foreach ($noches as $noche) {
            if ($noche->linea !== $linea->linea || $noche->fecha->lt($linea->entrada) || $noche->fecha->gte($linea->salida)) {
                continue;
            }

            $manana = $noche->fecha->addDay()->toDateString();
            $producto = $noche->codRegimen === null ? null : ($productos[$noche->codRegimen] ?? null);
            $cantidad = $noche->conDesayuno && $producto ? $noche->adultos + $noche->ninos + ($bebesDesayunan ? $noche->bebes : 0) : 0;

            $filas[] = [
                'origen' => Derecho::REGIMEN,
                'noche' => $noche->fecha->toDateString(),
                'regimen' => $noche->regimen === null ? null : mb_substr($noche->regimen, 0, 20),
                'articulo_icg' => $noche->codRegimen,
                'producto_id' => $producto,
                'sin_comida' => $noche->conDesayuno && ! $producto,
                'adultos' => $noche->adultos,
                'ninos' => $noche->ninos,
                'bebes' => $noche->bebes,
                'cantidad' => $cantidad,
                'desde' => $manana,
                'hasta' => $manana,
            ];
        }

        return $filas;
    }

    /**
     * @param  list<AdicionalIcg>  $adicionales
     * @param  array<string, int>  $productos
     */
    private function adicionales(LineaReservaIcg $linea, array $adicionales, array $productos): array
    {
        $filas = [];

        foreach ($adicionales as $cargo) {
            $unidades = (int) round($cargo->unidades);

            if ($cargo->linea !== $linea->linea || $unidades <= 0 || $cargo->fecha->gt($linea->salida) || ! isset($productos[$cargo->articulo])) {
                continue;
            }

            $filas[] = [
                'origen' => Derecho::ADICIONAL,
                'cargado_el' => $cargo->fecha->toDateString(),
                'articulo_icg' => $cargo->articulo,
                'descripcion' => $cargo->descripcion === null ? null : mb_substr($cargo->descripcion, 0, 100),
                'producto_id' => $productos[$cargo->articulo],
                'cantidad' => $unidades,
                'desde' => $cargo->fecha->max($linea->entrada)->toDateString(),
                'hasta' => $linea->salida->toDateString(),
            ];
        }

        return $filas;
    }
}
