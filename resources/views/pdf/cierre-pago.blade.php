{{-- Reporte del cierre de pago (V0.1 R34, R35, R39). En USD; el equivalente en Bs usa la tasa acordada (R31). --}}
@php $d = fn ($v) => \App\Support\Dinero::formato($v); @endphp
<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><title>Cierre de pago {{ $cierre->id }}</title>@include('pdf.tablero-estilos')</head>
<body>
    <h1>Cierre de pago N.º {{ $cierre->id }} · {{ $cierre->restaurante->nombre }}</h1>
    <p class="sub">
        {{ $hotel?->nombre }} · {{ $cierre->restaurante->empresa }}{{ $cierre->restaurante->rif ? ' · RIF '.$cierre->restaurante->rif : '' }}<br>
        Días: {{ $cierre->dias() }} · Cerrado por {{ $cierre->cerrador?->name }} el {{ $cierre->cerrado_en->format('d/m/Y H:i') }}
    </p>

    <h2>Desayunos por día</h2>
    <table>
        <thead><tr><th>Día</th><th class="n">Desayunos</th><th class="n">Costo USD</th></tr></thead>
        <tbody>
            @forelse ($r['dias'] as $dia)
                <tr><td>{{ \Illuminate\Support\Carbon::parse($dia->dia)->format('d/m/Y') }}</td><td class="n">{{ $dia->desayunos }}</td><td class="n">{{ $d($dia->costo_usd) }}</td></tr>
            @empty
                <tr><td colspan="3">Sin desayunos en esos días.</td></tr>
            @endforelse
            <tr class="total"><td>Total desayunos</td><td class="n">{{ $r['desayunos'] }}</td><td class="n">{{ $d($r['consumos_usd']) }}</td></tr>
        </tbody>
    </table>

    <h2>Por tipo de ticket</h2>
    <table>
        <thead><tr><th>Tipo</th><th class="n">Desayunos</th><th class="n">Costo USD</th></tr></thead>
        <tbody>
            @foreach ($r['por_tipo'] as $p)
                <tr><td>{{ $p->tipo }}</td><td class="n">{{ $p->desayunos }}</td><td class="n">{{ $d($p->costo_usd) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h2>Ajustes de cuadre</h2>
    <table>
        <thead><tr><th>Día</th><th>Motivo</th><th>Hecho por</th><th class="n">USD</th></tr></thead>
        <tbody>
            @forelse ($r['ajustes'] as $a)
                <tr><td>{{ $a->dia?->format('d/m/Y') }}</td><td>{{ $a->motivo }}</td><td>{{ $a->creador?->name }}</td><td class="n">{{ $d($a->monto_usd) }}</td></tr>
            @empty
                <tr><td colspan="4">Sin ajustes.</td></tr>
            @endforelse
            <tr class="total"><td colspan="3">Total ajustes</td><td class="n">{{ $d($r['ajustes_usd']) }}</td></tr>
        </tbody>
    </table>

    <h2>Total a pagar</h2>
    <table>
        <tbody>
            <tr><td>Desayunos</td><td class="n">USD {{ $d($r['consumos_usd']) }}</td></tr>
            <tr><td>Ajustes</td><td class="n">USD {{ $d($r['ajustes_usd']) }}</td></tr>
            <tr class="total"><td>Total</td><td class="n">USD {{ $d($cierre->total_usd) }}</td></tr>
            <tr><td>Tasa acordada{{ $cierre->tasa_referencia ? ' (referencia del ICG: '.number_format((float) $cierre->tasa_referencia, 4, ',', '.').')' : '' }}</td><td class="n">{{ number_format((float) $cierre->tasa_acordada, 4, ',', '.') }}</td></tr>
            <tr class="total"><td>Equivalente en bolívares</td><td class="n">Bs. {{ $d($cierre->total_bs) }}</td></tr>
        </tbody>
    </table>
    <p class="nota">Los montos se llevan en USD. El equivalente en bolívares usa la tasa acordada al cerrar. Este documento tiene una huella SHA-256 guardada en el sistema para comprobar que no cambió.</p>
</body>
</html>
