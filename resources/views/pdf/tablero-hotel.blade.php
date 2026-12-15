{{-- Tablero del hotel impreso (P3.3-07): las mismas cifras de la pantalla. --}}
@php $d = fn ($v) => \App\Support\Reportes\Reporte::dinero($v); @endphp
<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><title>Indicadores {{ $periodo->codigo }}</title>@include('pdf.tablero-estilos')</head>
<body>
    <h1>Indicadores · periodo {{ $periodo->codigo }}</h1>
    <p class="sub">{{ $hotel->nombre }} · {{ $periodo->estaCerrado() ? 'Cerrado' : 'Abierto (cifras al momento de imprimir)' }} · Impreso el {{ now()->format('d/m/Y H:i') }}</p>

    <h2>Resumen del periodo</h2>
    <table>
        <thead><tr><th>Concepto</th><th class="n">USD</th><th class="n">Bs</th></tr></thead>
        <tbody>
            <tr><td>Desayunos entregados</td><td class="n" colspan="2">{{ $resumen->desayunos }}</td></tr>
            <tr><td>Costo</td><td class="n">{{ $d($resumen->costo_usd) }}</td><td class="n">{{ $d($resumen->costo_bs) }}</td></tr>
            <tr><td>Precio de referencia</td><td class="n">{{ $d($resumen->precio_usd) }}</td><td class="n">{{ $d($resumen->precio_bs) }}</td></tr>
            <tr class="total"><td>Diferencia (precio - costo)</td><td class="n">{{ $d($resumen->dif_usd) }}</td><td class="n">{{ $d($resumen->dif_bs) }}</td></tr>
        </tbody>
    </table>

    <h2>A pagar por restaurante</h2>
    <table>
        <thead><tr><th>Restaurante</th><th class="n">Desayunos</th><th class="n">Consumos USD</th><th class="n">Consumos Bs</th><th class="n">Ajustes USD</th><th class="n">Ajustes Bs</th><th class="n">Total USD</th><th class="n">Total Bs</th></tr></thead>
        <tbody>
            @foreach ($aPagar as $r)
                <tr><td>{{ $r->restaurante }}</td><td class="n">{{ $r->desayunos }}</td><td class="n">{{ $d($r->costo_usd) }}</td><td class="n">{{ $d($r->costo_bs) }}</td><td class="n">{{ $d($r->ajustes_usd) }}</td><td class="n">{{ $d($r->ajustes_bs) }}</td><td class="n">{{ $d($r->total_usd) }}</td><td class="n">{{ $d($r->total_bs) }}</td></tr>
            @endforeach
            <tr class="total"><td>Total del periodo</td><td class="n">{{ (int) $totalAPagar->desayunos }}</td><td class="n">{{ $d($totalAPagar->costo_usd) }}</td><td class="n">{{ $d($totalAPagar->costo_bs) }}</td><td class="n">{{ $d($totalAPagar->ajustes_usd) }}</td><td class="n">{{ $d($totalAPagar->ajustes_bs) }}</td><td class="n">{{ $d($totalAPagar->total_usd) }}</td><td class="n">{{ $d($totalAPagar->total_bs) }}</td></tr>
        </tbody>
    </table>

    <h2>Cuadre de desayunos</h2>
    <table>
        <tbody>
            <tr><td>Entregados y aprobados</td><td class="n">{{ (int) $totalAPagar->desayunos }}</td></tr>
            <tr><td>Contingencias por aprobar ({{ $pendientes->lineas }} línea(s))</td><td class="n">{{ $pendientes->desayunos }}</td></tr>
            <tr><td>No consumidos, a favor del hotel (al costo USD {{ $d($noConsumidos->reduce(fn ($s, $n) => \App\Support\Reportes\Reporte::sumar($s, $n['usd']), '0')) }})</td><td class="n">{{ $noConsumidos->sum('desayunos') }}</td></tr>
        </tbody>
    </table>
    <p class="nota">No consumidos: de las tarjetas que vencieron este mes por check-out. Solo información, no se pagan.</p>

    <h2>Año {{ $periodo->anio }}</h2>
    <table>
        <thead><tr><th>Periodo</th><th class="n">Desayunos</th><th class="n">Costo USD</th><th class="n">Costo Bs</th></tr></thead>
        <tbody>
            @foreach ($anio as $m)
                <tr><td>{{ $m->codigo }}</td><td class="n">{{ $m->desayunos }}</td><td class="n">{{ $d($m->costo_usd) }}</td><td class="n">{{ $d($m->costo_bs) }}</td></tr>
            @endforeach
            <tr class="total"><td>Total del año</td><td class="n">{{ $anio->sum('desayunos') }}</td><td class="n">{{ $d(\App\Support\Reportes\Reporte::sumar(...$anio->pluck('costo_usd')->all())) }}</td><td class="n">{{ $d(\App\Support\Reportes\Reporte::sumar(...$anio->pluck('costo_bs')->all())) }}</td></tr>
        </tbody>
    </table>

    <h2>Alertas</h2>
    <table>
        <tbody>
            <tr><td>Tarjetas anuladas este mes por cancelación en el ICG</td><td class="n">{{ $alertas['anuladas']->count() }}</td></tr>
            <tr><td>Tarjetas activas con la reserva en un estado que no da desayuno</td><td class="n">{{ $alertas['sinDerecho']->count() }}</td></tr>
        </tbody>
    </table>

    <h2>Rechazos del periodo por motivo</h2>
    <table>
        <tbody>
            @forelse ($rechazosPorMotivo as $motivo => $total)
                <tr><td>{{ $motivo }}</td><td class="n">{{ $total }}</td></tr>
            @empty
                <tr><td>Ninguno.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
