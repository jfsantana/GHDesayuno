<?php

namespace App\Support\Derechos;

use App\Models\Derecho;
use App\Models\TipoComida;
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
 * - Tipos de comida (Fase 4.8, Jesús 2026-12-18): el régimen da cada tipo que incluye en el ICG.
 *   La noche N da la CENA del día N y el DESAYUNO del día N+1; el ALMUERZO del día N+1 solo si ese día no es el
 *   de salida (el día de salida solo da desayuno). Un consumo es del tipo de su comida.
 */
final class CalculoDerechos
{
    /**
     * @param  list<NocheIcg>  $noches
     * @param  list<AdicionalIcg>  $adicionales
     * @param  array<string, array<string, int>>  $productos  Artículo del ICG => tipo => id de la comida (Comidas → Artículo del ICG)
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

            $comidas = $noche->codRegimen === null ? [] : ($productos[$noche->codRegimen] ?? []);
            $personas = $noche->adultos + $noche->ninos + ($bebesDesayunan ? $noche->bebes : 0);

            // Las marcas del régimen del ICG (desayuno, almuerzo, cena), cada una al tipo de comida del hotel que la da.
            // La cena es de la misma noche; el desayuno y el almuerzo, del día siguiente (sin almuerzo el día de salida).
            foreach (TipoComida::REGIMENES as $marca) {
                $tipoComida = TipoComida::delRegimen($marca);
                $tipo = $tipoComida->codigo ?? $marca;
                $dia = $marca === 'CENA' ? $noche->fecha : $noche->fecha->addDay();
                // Un tipo inactivo no se da: el hotel no ofrece esa comida.
                $incluye = $noche->incluye($marca) && ($tipoComida?->activo ?? false) && ! ($marca === 'ALMUERZO' && $dia->gte($linea->salida));

                // La fila del desayuno se guarda siempre (muestra la noche aunque no dé nada); las otras, solo si las incluye.
                if (! $incluye && $marca !== 'DESAYUNO') {
                    continue;
                }

                $producto = $comidas[$tipo] ?? null;

                $filas[] = [
                    'origen' => Derecho::REGIMEN,
                    'tipo' => $tipo,
                    'noche' => $noche->fecha->toDateString(),
                    'regimen' => $noche->regimen === null ? null : mb_substr($noche->regimen, 0, 20),
                    'articulo_icg' => $noche->codRegimen,
                    'producto_id' => $producto,
                    'sin_comida' => $incluye && ! $producto,
                    'adultos' => $noche->adultos,
                    'ninos' => $noche->ninos,
                    'bebes' => $noche->bebes,
                    'cantidad' => $incluye && $producto ? $personas : 0,
                    'desde' => $dia->toDateString(),
                    'hasta' => $dia->toDateString(),
                ];
            }
        }

        return $filas;
    }

    /**
     * @param  list<AdicionalIcg>  $adicionales
     * @param  array<string, array<string, int>>  $productos
     */
    private function adicionales(LineaReservaIcg $linea, array $adicionales, array $productos): array
    {
        $filas = [];

        foreach ($adicionales as $cargo) {
            $unidades = (int) round($cargo->unidades);

            if ($cargo->linea !== $linea->linea || $unidades <= 0 || $cargo->fecha->gt($linea->salida) || empty($productos[$cargo->articulo])) {
                continue;
            }

            // Un artículo de consumo está en una sola comida: su tipo es el de esa comida.
            $tipo = array_key_first($productos[$cargo->articulo]);

            $filas[] = [
                'origen' => Derecho::ADICIONAL,
                'tipo' => $tipo,
                'cargado_el' => $cargo->fecha->toDateString(),
                'articulo_icg' => $cargo->articulo,
                'descripcion' => $cargo->descripcion === null ? null : mb_substr($cargo->descripcion, 0, 100),
                'producto_id' => $productos[$cargo->articulo][$tipo],
                'cantidad' => $unidades,
                'desde' => $cargo->fecha->max($linea->entrada)->toDateString(),
                'hasta' => $linea->salida->toDateString(),
            ];
        }

        return $filas;
    }
}
