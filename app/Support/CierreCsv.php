<?php

namespace App\Support;

use App\Models\Empresa;
use App\Models\Pago;
use Illuminate\Support\Carbon;

/**
 * Cierre en CSV para Excel en español: BOM UTF-8, separador `;` y coma decimal.
 */
final class CierreCsv
{
    public function __construct(private readonly CierreEvento $cierre, private readonly Empresa $empresa) {}

    /** @param  resource  $salida */
    public function escribir($salida): void
    {
        // El BOM hace que Excel reconozca las tildes y la ñ.
        fwrite($salida, "\xEF\xBB\xBF");

        $evento = $this->cierre->evento;
        $totales = $this->cierre->totales();

        $this->filas($salida, [
            ['Cierre del evento'],
            ['Empresa', $this->empresa->nombre],
            ['Evento', $evento->nombre],
            ['Fecha del evento', $evento->fecha_evento->format('d/m/Y')],
            ['Generado', now()->format('d/m/Y H:i')],
            ['Tasa usada para Bs. (por $)', $this->numero(Dinero::centavos($evento->tasa_cambio))],
            ['Total recaudado ($)', $this->numero($totales['recaudado'])],
            ['Total recaudado (Bs.)', $this->bolivares($totales['recaudado'])],
            ['Pagos registrados', $totales['pagos']],
            [],
            ['VENTAS POR PUESTO Y PRODUCTO'],
            ['Puesto', 'Producto', 'Vendidos', 'Entregados', 'Pendientes', 'Importe ($)', 'Importe (Bs.)'],
        ]);

        $productos = $this->cierre->porProducto();

        $this->filas($salida, $productos->map(fn (array $p) => [
            $p['puesto'], $p['producto'], $p['vendidos'], $p['entregados'], $p['pendientes'],
            $this->numero($p['importe']), $this->bolivares($p['importe']),
        ]));

        $this->filas($salida, [
            ['TOTAL', '', $productos->sum('vendidos'), $productos->sum('entregados'), $productos->sum('pendientes'),
                $this->numero($productos->sum('importe')), $this->bolivares($productos->sum('importe'))],
            [],
            ['RECAUDACIÓN POR MÉTODO DE PAGO'],
            ['Método', 'Pagos', 'Total ($)', 'Total (Bs.)'],
        ]);

        $this->filas($salida, $this->cierre->porMetodo()->map(fn (array $m) => [
            $m['nombre'], $m['pagos'], $this->numero($m['total']), $this->bolivares($m['total']),
        ]));

        $this->filas($salida, [[], ['CUADRE POR CAJERO'], ['Cajero', 'Usuario', 'Pagos', 'Total ($)', 'Total (Bs.)']]);

        $this->filas($salida, $this->cierre->porCajero()->map(fn (array $c) => [
            $c['nombre'], $c['usuario'], $c['pagos'], $this->numero($c['total']), $this->bolivares($c['total']),
        ]));

        $this->filas($salida, [[], ['DETALLE DE PAGOS'], ['Fecha y hora', 'Tarjeta', 'Cliente', 'Cajero', 'Método', 'Referencia', 'Monto ($)', 'Monto (Bs.)']]);

        $this->filas($salida, $this->cierre->detallePagos()->map(function (object $pago) {
            $monto = Dinero::centavos($pago->monto);

            return [
                Carbon::parse($pago->created_at)->format('d/m/Y H:i:s'), $pago->tarjeta_codigo, $pago->nombre_cliente,
                $pago->cajero, Pago::METODOS[$pago->metodo_pago], $pago->referencia,
                $this->numero($monto), $this->bolivares($monto),
            ];
        }));
    }

    private function filas($salida, iterable $filas): void
    {
        foreach ($filas as $fila) {
            fputcsv($salida, array_map($this->celda(...), $fila), separator: ';', enclosure: '"', escape: '', eol: "\r\n");
        }
    }

    /**
     * Un texto que empieza como una fórmula (p. ej. un nombre "=1+1") se antepone con
     * apóstrofo para que Excel no lo ejecute.
     */
    private function celda(mixed $valor): mixed
    {
        return is_string($valor) && preg_match('/^[=+\-@\t\r]/', $valor) ? "'".$valor : $valor;
    }

    /** 1234567 centavos → "12345,67" (sin separador de miles, para que Excel lo trate como número). */
    private function numero(int $centavos): string
    {
        return number_format($centavos / 100, 2, ',', '');
    }

    private function bolivares(int $centavos): string
    {
        return $this->numero($this->cierre->enBolivares($centavos));
    }
}
