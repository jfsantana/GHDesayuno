{{-- Tablero del hotel impreso (P3.3-07): las mismas cifras de la pantalla. --}}
@php $d = fn ($v) => \App\Support\Dinero::formato($v); @endphp
<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><title>Indicadores {{ $periodo->codigo }}</title>@include('pdf.tablero-estilos')</head>
<body>
    <h1>Indicadores · semana {{ $periodo->codigo }}</h1>
    <p class="sub">{{ $hotel->nombre }} · {{ $periodo->descripcion() }} · cifras en USD al momento de imprimir · Impreso el {{ now()->format('d/m/Y H:i') }}</p>

    <h2>Resumen de la semana</h2>
    <table>
        <thead><tr><th>Concepto</th><th class="n">USD</th></tr></thead>
        <tbody>
            <tr><td>Desayunos entregados</td><td class="n">{{ $resumen->desayunos }}</td></tr>
            <tr><td>Costo</td><td class="n">{{ $d($resumen->costo_usd) }}</td></tr>
            <tr><td>Precio de referencia</td><td class="n">{{ $d($resumen->precio_usd) }}</td></tr>
            <tr class="total"><td>Diferencia (precio - costo)</td><td class="n">{{ $d($resumen->dif_usd) }}</td></tr>
        </tbody>
    </table>

    <h2>A pagar por restaurante</h2>
    <table>
        <thead><tr><th>Restaurante</th><th class="n">Desayunos</th><th class="n">Consumos USD</th><th class="n">Ajustes USD</th><th class="n">Total USD</th><th class="n">Pagado USD</th><th class="n">Pendiente USD</th></tr></thead>
        <tbody>
            @foreach ($aPagar as $r)
                <tr><td>{{ $r->restaurante }}</td><td class="n">{{ $r->desayunos }}</td><td class="n">{{ $d($r->costo_usd) }}</td><td class="n">{{ $d($r->ajustes_usd) }}</td><td class="n">{{ $d($r->total_usd) }}</td><td class="n">{{ $d($r->pagado_usd) }}</td><td class="n">{{ $d($r->pendiente_usd) }}</td></tr>
            @endforeach
            <tr class="total"><td>Total de la semana</td><td class="n">{{ $totalAPagar->desayunos }}</td><td class="n">{{ $d($totalAPagar->costo_usd) }}</td><td class="n">{{ $d($totalAPagar->ajustes_usd) }}</td><td class="n">{{ $d($totalAPagar->total_usd) }}</td><td class="n">{{ $d($totalAPagar->pagado_usd) }}</td><td class="n">{{ $d($totalAPagar->pendiente_usd) }}</td></tr>
        </tbody>
    </table>

    <h2>Cuadre de desayunos</h2>
    <table>
        <tbody>
            <tr><td>Entregados y aprobados</td><td class="n">{{ (int) $totalAPagar->desayunos }}</td></tr>
            <tr><td>Contingencias por aprobar ({{ $pendientes->lineas }} línea(s))</td><td class="n">{{ $pendientes->desayunos }}</td></tr>
            <tr><td>No consumidos, a favor del hotel (al costo USD {{ $d(\App\Support\Dinero::sumar(...$noConsumidos->pluck('usd')->all())) }})</td><td class="n">{{ $noConsumidos->sum('desayunos') }}</td></tr>
        </tbody>
    </table>
    <p class="nota">No consumidos: de las tarjetas que vencieron esta semana por check-out. Solo información, no se pagan.</p>

    <h2>Últimas 12 semanas</h2>
    <table>
        <thead><tr><th>Semana</th><th class="n">Desayunos</th><th class="n">Costo USD</th></tr></thead>
        <tbody>
            @foreach ($anio as $m)
                <tr><td>{{ $m->codigo }} · {{ $m->descripcion }}</td><td class="n">{{ $m->desayunos }}</td><td class="n">{{ $d($m->costo_usd) }}</td></tr>
            @endforeach
            <tr class="total"><td>Total de las 12 semanas</td><td class="n">{{ $anio->sum('desayunos') }}</td><td class="n">{{ $d(\App\Support\Dinero::sumar(...$anio->pluck('costo_usd')->all())) }}</td></tr>
        </tbody>
    </table>

    <h2>Alertas</h2>
    <table>
        <tbody>
            <tr><td>Tarjetas anuladas esta semana por cancelación en el ICG</td><td class="n">{{ $alertas['anuladas']->count() }}</td></tr>
            <tr><td>Tarjetas activas con la reserva en un estado que no da desayuno</td><td class="n">{{ $alertas['sinDerecho']->count() }}</td></tr>
            <tr><td>Habitaciones con régimen de desayuno sin comida creada (no reciben ticket)</td><td class="n">{{ $alertas['sinComida']->sum('habitaciones') }}</td></tr>
        </tbody>
    </table>

    <h2>Rechazos de la semana por motivo</h2>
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
