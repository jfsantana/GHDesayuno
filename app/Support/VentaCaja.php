<?php

namespace App\Support;

use App\Exceptions\OperacionRechazada;
use App\Models\Evento;
use App\Models\Pago;
use App\Models\Tarjeta;
use App\Models\User;
use App\Models\VentaItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Activación y recarga de tarjetas con un pago que el cajero ya cobró por fuera.
 */
final class VentaCaja
{
    /**
     * @param  array{operacion: string, codigo: string, items: list<array{producto_id: int, cantidad: int}>, total: mixed, tasa: mixed, nombre_cliente: ?string, metodo_pago: string, referencia: ?string, confirmar_recarga: bool}  $datos
     * @return array Respuesta para la pantalla de caja.
     *
     * @throws OperacionRechazada
     */
    public function procesar(User $cajero, array $datos): array
    {
        if ($previa = $this->yaRegistrada($cajero, $datos['operacion'])) {
            return $previa;
        }

        try {
            return DB::transaction(fn () => $this->registrar($cajero, $datos), 3);
        } catch (UniqueConstraintViolationException $error) {
            // El mismo pedido llegó dos veces a la vez: gana el primero y este se deshace.
            return $this->yaRegistrada($cajero, $datos['operacion']) ?? throw $error;
        }
    }

    private function registrar(User $cajero, array $datos): array
    {
        $codigo = $datos['codigo'];

        // El bloqueo pone en fila dos cobros simultáneos sobre la misma tarjeta.
        $tarjeta = ReglasTarjeta::buscar($cajero->empresa, $codigo, bloquear: true);

        // Pudo registrarse mientras se esperaba el bloqueo.
        if ($previa = $this->yaRegistrada($cajero, $datos['operacion'])) {
            return $previa;
        }

        $evento = ReglasTarjeta::exigirEventoVigente($cajero->empresa, $tarjeta, fn () => $this->catalogo($cajero));

        if ($tarjeta->estado === 'anulada') {
            throw new OperacionRechazada('anulada', 'Esta tarjeta fue anulada y no se puede usar. Toma otra tarjeta.');
        }

        $esNueva = $tarjeta->estado === 'virgen';
        $nombre = Str::squish((string) $datos['nombre_cliente']);

        if ($esNueva && $nombre === '') {
            throw new OperacionRechazada('falta_nombre', 'Escribe el nombre del cliente: esta tarjeta es nueva sin uso.');
        }

        // Evita cargarle el pedido de una persona a la tarjeta de otra.
        if (! $esNueva && $nombre !== '' && ! $datos['confirmar_recarga'] && ! $this->mismoNombre($nombre, (string) $tarjeta->nombre_cliente)) {
            throw new OperacionRechazada(
                'confirmar_recarga',
                "Esta tarjeta ya está a nombre de {$tarjeta->nombre_cliente}.",
                ['nombre_cliente' => $tarjeta->nombre_cliente],
            );
        }

        [$lineas, $total] = $this->lineas($cajero, $evento, $datos);

        $this->cargar($tarjeta, $lineas);

        if ($esNueva) {
            $tarjeta->fill([
                'nombre_cliente' => $nombre,
                'activado_por' => $cajero->id,
                'activado_en' => now(),
            ]);
        }

        // Una tarjeta completada vuelve a tener retiros pendientes.
        $tarjeta->estado = 'activa';
        $tarjeta->save();

        $pago = $tarjeta->pagos()->create([
            'usuario_id' => $cajero->id,
            'monto' => Dinero::decimal($total),
            'metodo_pago' => $datos['metodo_pago'],
            'referencia' => $datos['referencia'],
            'operacion' => $datos['operacion'],
        ]);

        return $this->respuesta($pago, $tarjeta, recarga: ! $esNueva, mensaje: "✅ Pago confirmado y pedido cargado en la tarjeta {$tarjeta->codigo}. Entrégasela al cliente.");
    }

    /**
     * Valida el pedido con los precios de la base de datos.
     *
     * @return array{0: Collection<int, array{producto_id: int, cantidad: int, precio: int}>, 1: int} Líneas y total en centavos.
     */
    private function lineas(User $cajero, Evento $evento, array $datos): array
    {
        $pedido = collect($datos['items']);
        $productos = CatalogoCaja::vendibles($evento)->whereKey($pedido->pluck('producto_id'))->get()->keyBy('id');

        if ($productos->count() !== $pedido->count()) {
            throw new OperacionRechazada('catalogo', 'Un producto ya no está disponible. Revisa el pedido antes de cobrar.', $this->catalogo($cajero));
        }

        $lineas = $pedido->map(fn (array $item) => [
            'producto_id' => (int) $item['producto_id'],
            'cantidad' => (int) $item['cantidad'],
            'precio' => Dinero::centavos($productos[$item['producto_id']]->precio),
        ]);
        $total = $lineas->sum(fn (array $linea) => $linea['precio'] * $linea['cantidad']);

        // Lo registrado debe ser exactamente lo que el cajero vio y cobró.
        if ($total !== Dinero::centavos($datos['total']) || Dinero::centavos($evento->tasa_cambio) !== Dinero::centavos($datos['tasa'])) {
            throw new OperacionRechazada('catalogo', 'Cambiaron los precios o la tasa. Revisa el nuevo total antes de cobrar y confirmar.', $this->catalogo($cajero));
        }

        return [$lineas, $total];
    }

    private function cargar(Tarjeta $tarjeta, Collection $lineas): void
    {
        $existentes = $tarjeta->ventaItems()->lockForUpdate()->get()->keyBy('producto_id');

        foreach ($lineas as $linea) {
            $item = $existentes->get($linea['producto_id']);

            if (! $item) {
                VentaItem::create([
                    'tarjeta_codigo' => $tarjeta->codigo,
                    'producto_id' => $linea['producto_id'],
                    'cantidad_comprada' => $linea['cantidad'],
                    'precio_unitario' => Dinero::decimal($linea['precio']),
                ]);

                continue;
            }

            // Si el precio cambió entre compras, queda el promedio para que las ventas cuadren con lo cobrado.
            $cantidad = $item->cantidad_comprada + $linea['cantidad'];
            $importe = Dinero::centavos($item->precio_unitario) * $item->cantidad_comprada + $linea['precio'] * $linea['cantidad'];

            $item->update([
                'cantidad_comprada' => $cantidad,
                'precio_unitario' => Dinero::decimal((int) round($importe / $cantidad)),
            ]);
        }
    }

    /** Respuesta para un pedido que ya se había guardado: no se cobra de nuevo. */
    private function yaRegistrada(User $cajero, string $operacion): ?array
    {
        $pago = Pago::where('operacion', $operacion)->where('usuario_id', $cajero->id)->first();

        return $pago ? $this->respuesta(
            $pago,
            $pago->tarjeta,
            recarga: false,
            mensaje: "✅ Este pedido ya había quedado cargado en la tarjeta {$pago->tarjeta_codigo}. No se registró otro pago. Entrégasela al cliente.",
            repetida: true,
        ) : null;
    }

    private function respuesta(Pago $pago, Tarjeta $tarjeta, bool $recarga, string $mensaje, bool $repetida = false): array
    {
        $total = Dinero::centavos($pago->monto);

        return [
            'ok' => true,
            'mensaje' => $mensaje,
            'codigo' => $tarjeta->codigo,
            'nombre_cliente' => $tarjeta->nombre_cliente,
            'recarga' => $recarga,
            'repetida' => $repetida,
            'total' => Dinero::dolares($total),
            'total_bs' => Dinero::bolivares(Dinero::aBolivares($total, $tarjeta->evento->tasa_cambio)),
        ];
    }

    private function catalogo(User $cajero): array
    {
        return ['catalogo' => CatalogoCaja::para($cajero->empresa)];
    }

    private function mismoNombre(string $uno, string $otro): bool
    {
        $normal = fn (string $nombre) => Str::lower(Str::ascii(Str::squish($nombre)));

        return $normal($uno) === $normal($otro);
    }
}
