{{-- Tablero del restaurante impreso: sin precio de venta ni nombres. --}}
@php $d = fn ($v) => \App\Support\Dinero::formato($v); @endphp
<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><title>Tablero {{ $periodo->codigo }}</title>@include('pdf.tablero-estilos')</head>
<body>
    <h1>Tablero · {{ $restaurante->nombre }} · semana {{ $periodo->codigo }}</h1>
    <p class="sub">{{ $hotel->nombre }} · {{ $periodo->descripcion() }} · cifras en USD al momento de imprimir · Impreso el {{ now()->format('d/m/Y H:i') }}</p>

    <table>
        <tbody>
            <tr><td>Desayunos entregados</td><td class="n">{{ $resumen->desayunos }}</td></tr>
            <tr><td>Costo USD</td><td class="n">{{ $d($resumen->costo_usd) }}</td></tr>
            <tr><td>Contingencias por aprobar ({{ $pendientes->lineas }} línea(s))</td><td class="n">{{ $pendientes->desayunos }}</td></tr>
        </tbody>
    </table>

    <h2>Por día</h2>
    <table>
        <thead><tr><th>Día</th><th class="n">Entregas</th><th class="n">Desayunos</th><th class="n">Costo USD</th></tr></thead>
        <tbody>
            @forelse ($dias as $r)
                <tr><td>{{ \Illuminate\Support\Carbon::parse($r->dia)->format('d/m/Y') }}</td><td class="n">{{ $r->entregas }}</td><td class="n">{{ $r->desayunos }}</td><td class="n">{{ $d($r->costo_usd) }}</td></tr>
            @empty
                <tr><td colspan="4">Sin entregas en la semana.</td></tr>
            @endforelse
            <tr class="total"><td>Total</td><td class="n">{{ $dias->sum('entregas') }}</td><td class="n">{{ $resumen->desayunos }}</td><td class="n">{{ $d($resumen->costo_usd) }}</td></tr>
        </tbody>
    </table>
</body>
</html>
