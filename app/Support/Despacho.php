<?php

namespace App\Support;

use App\Exceptions\OperacionRechazada;
use App\Models\Empresa;
use App\Models\EntregaLog;
use App\Models\Puesto;
use App\Models\Tarjeta;
use App\Models\User;
use App\Models\VentaItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consulta y entrega de productos en un puesto.
 */
final class Despacho
{
    private const FALTAN = '✅ Entregado. Devuelve la tarjeta al cliente (aún le faltan retiros en otros puestos).';

    private const COMPLETO = '🎉 Pedido 100% completado. La tarjeta quedó vacía.';

    /**
     * Pedido de una tarjeta visto desde un puesto. No modifica nada.
     *
     * @throws OperacionRechazada
     */
    public function consultar(Empresa $empresa, Puesto $puesto, string $codigo): array
    {
        $tarjeta = ReglasTarjeta::buscar($empresa, $codigo);
        $this->exigirEntregable($empresa, $tarjeta);

        return $this->ficha($tarjeta, $puesto);
    }

    /**
     * @param  array{operacion: string, codigo: string, item_id: int, cantidad: int}  $datos
     *
     * @throws OperacionRechazada
     */
    public function entregar(User $voluntario, Empresa $empresa, Puesto $puesto, array $datos): array
    {
        if ($previa = $this->yaRegistrada($voluntario, $puesto, $datos['operacion'])) {
            return $previa;
        }

        try {
            return DB::transaction(fn () => $this->registrar($voluntario, $empresa, $puesto, $datos), 3);
        } catch (UniqueConstraintViolationException $error) {
            return $this->yaRegistrada($voluntario, $puesto, $datos['operacion']) ?? throw $error;
        }
    }

    private function registrar(User $voluntario, Empresa $empresa, Puesto $puesto, array $datos): array
    {
        // Mismo orden de bloqueo que la caja (tarjeta y luego sus productos) para no trabarse entre sí.
        $tarjeta = ReglasTarjeta::buscar($empresa, $datos['codigo'], bloquear: true);

        if ($previa = $this->yaRegistrada($voluntario, $puesto, $datos['operacion'])) {
            return $previa;
        }

        $this->exigirEntregable($empresa, $tarjeta);

        $items = $tarjeta->ventaItems()->with('producto.puesto')->lockForUpdate()->get();
        $item = $items->firstWhere('id', $datos['item_id']);

        if (! $item) {
            throw new OperacionRechazada('item', 'Ese producto no está en esta tarjeta.', ['tarjeta' => $this->ficha($tarjeta, $puesto)]);
        }

        // Nadie descuenta productos de un puesto que no está atendiendo.
        if ($item->producto->puesto_id !== $puesto->id) {
            throw new OperacionRechazada(
                'otro_puesto',
                "«{$item->producto->nombre}» se entrega en «{$item->producto->puesto->nombre}», no en este puesto.",
                ['tarjeta' => $this->ficha($tarjeta, $puesto)],
            );
        }

        $cantidad = (int) $datos['cantidad'];

        if ($cantidad > $item->cantidadPendiente()) {
            $queda = $item->cantidadPendiente();

            throw new OperacionRechazada(
                'sin_pendiente',
                $queda === 0
                    ? "«{$item->producto->nombre}» ya fue entregado por completo. No entregues nada más."
                    : "De «{$item->producto->nombre}» solo quedan {$queda} por entregar.",
                ['tarjeta' => $this->ficha($tarjeta, $puesto)],
            );
        }

        $item->update(['cantidad_retirada' => $item->cantidad_retirada + $cantidad]);

        $entrega = $item->entregas()->create([
            'usuario_id' => $voluntario->id,
            'cantidad_entregada' => $cantidad,
            'operacion' => $datos['operacion'],
        ]);

        // Cuenta lo pendiente en toda la tarjeta, no solo en este puesto.
        $tarjeta->estado = $items->sum(fn (VentaItem $i) => $i->cantidadPendiente()) > 0 ? 'activa' : 'completada';
        $tarjeta->save();

        return $this->respuesta($entrega, $tarjeta, $puesto);
    }

    /** Evento vigente y tarjeta activada, sin anular. */
    private function exigirEntregable(Empresa $empresa, Tarjeta $tarjeta): void
    {
        ReglasTarjeta::exigirEventoVigente($empresa, $tarjeta);

        if ($tarjeta->estado === 'anulada') {
            throw new OperacionRechazada('anulada', 'Esta tarjeta fue anulada. No entregues productos; envía al cliente a la caja.');
        }

        if ($tarjeta->estado === 'virgen') {
            throw new OperacionRechazada('sin_activar', 'Esta tarjeta es nueva sin uso: aún no ha sido activada en caja.');
        }
    }

    /** Separa lo que este puesto puede entregar de lo que solo se muestra. */
    private function ficha(Tarjeta $tarjeta, Puesto $puesto): array
    {
        $items = $tarjeta->ventaItems()->with('producto.puesto')->get()
            ->sortBy(fn (VentaItem $item) => [$item->producto->puesto->nombre, $item->producto->nombre])
            ->values();

        [$mios, $otros] = $items->partition(
            fn (VentaItem $item) => $item->producto->puesto_id === $puesto->id && $item->cantidadPendiente() > 0,
        );

        $linea = fn (VentaItem $item) => [
            'producto' => $item->producto->nombre,
            'puesto' => $item->producto->puesto->nombre,
            'comprada' => $item->cantidad_comprada,
            'retirada' => $item->cantidad_retirada,
            'pendiente' => $item->cantidadPendiente(),
            'de_este_puesto' => $item->producto->puesto_id === $puesto->id,
        ];

        return [
            'codigo' => $tarjeta->codigo,
            'nombre_cliente' => $tarjeta->nombre_cliente,
            'completada' => $items->sum(fn (VentaItem $item) => $item->cantidadPendiente()) === 0,
            'mios' => $mios->map(fn (VentaItem $item) => ['id' => $item->id, ...$linea($item)])->values()->all(),
            // Primero lo que el cliente todavía debe retirar en otro sitio.
            'otros' => $otros->sortBy(fn (VentaItem $item) => $item->cantidadPendiente() === 0)->map($linea)->values()->all(),
        ];
    }

    /** Respuesta para una entrega que ya se había guardado: no se descuenta otra vez. */
    private function yaRegistrada(User $voluntario, Puesto $puesto, string $operacion): ?array
    {
        $entrega = EntregaLog::where('operacion', $operacion)->where('usuario_id', $voluntario->id)->first();

        return $entrega ? $this->respuesta($entrega, $entrega->ventaItem->tarjeta, $puesto, repetida: true) : null;
    }

    private function respuesta(EntregaLog $entrega, Tarjeta $tarjeta, Puesto $puesto, bool $repetida = false): array
    {
        $ficha = $this->ficha($tarjeta, $puesto);

        return [
            'ok' => true,
            'mensaje' => $ficha['completada'] ? self::COMPLETO : self::FALTAN,
            'completada' => $ficha['completada'],
            'repetida' => $repetida,
            'entregado' => "{$entrega->cantidad_entregada} × {$entrega->ventaItem->producto->nombre}",
            'pendiente_aqui' => $this->resumen(collect($ficha['mios'])),
            'tarjeta' => $ficha,
        ];
    }

    private function resumen(Collection $lineas): ?string
    {
        return $lineas->isEmpty() ? null : $lineas->map(fn (array $l) => "{$l['pendiente']} × {$l['producto']}")->implode(', ');
    }
}
