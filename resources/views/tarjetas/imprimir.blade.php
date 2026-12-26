{{-- Ticket impreso para impresora térmica de 80 mm (V0.1 R17, Fase 4.3). Sin nombres, teléfono ni correo. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Ticket {{ $tarjeta->codigo }}</title>
    <style>
        @page { size: 80mm auto; margin: 3mm; }
        * { box-sizing: border-box; }
        body { width: 74mm; margin: 0 auto; font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #000; }
        h1 { font-size: 16px; margin: 0 0 2mm; text-align: center; }
        .centro { text-align: center; }
        .grande { font-size: 20px; font-weight: bold; }
        .codigo { font-family: 'Courier New', monospace; font-size: 24px; font-weight: bold; letter-spacing: 4px; }
        img { display: block; width: 50mm; height: 50mm; margin: 2mm auto; }
        table { width: 100%; border-collapse: collapse; margin-top: 2mm; }
        th, td { padding: 1mm 0; border-bottom: 1px dashed #000; text-align: left; }
        td.n, th.n { text-align: right; }
        .nota { margin-top: 3mm; font-size: 11px; text-align: center; }
        .acciones { margin: 4mm 0; text-align: center; }
        @media print { .acciones { display: none; } }
    </style>
</head>
<body>
    <h1>{{ $hotel?->nombre ?? config('app.name') }}</h1>
    @if ($tarjeta->esManual())
        {{-- Manual: sin el nombre del beneficiario (Fase 4.4, decisión 4). --}}
        <p class="centro grande">{{ $tarjeta->nombreTipo() }}</p>
        @if ($tarjeta->habitacion)
            <p class="centro">Habitación {{ $tarjeta->habitacion }}</p>
        @endif
    @else
        <p class="centro grande">Habitación {{ $tarjeta->habitacion ?? '—' }}</p>
    @endif
    <img src="{{ $qr }}" alt="Código QR del ticket {{ $tarjeta->codigo }}">
    <p class="centro codigo">{{ $tarjeta->codigo }}</p>
    <p class="centro">Del {{ $tarjeta->valido_desde->format('d/m/Y') }} al {{ $tarjeta->valido_hasta->format('d/m/Y') }}</p>
    @php
        // Fase 4.8: los tipos de comida del ticket, cada uno con su horario.
        $tiposTicket = \App\Support\Tarjetas\CupoHabitacion::tiposDe($tarjeta);
        $soloDesayuno = $tiposTicket === [\App\Models\Producto::DESAYUNO];
    @endphp
    @if ($hotel)
        @foreach ($tiposTicket as $t)
            @if ($hotel->textoHorario($t))
                <p class="centro">{{ \App\Models\Producto::etiquetaTipo($t) }} {{ $hotel->textoHorario($t) }}</p>
            @endif
        @endforeach
    @endif

    @if ($dias !== [] && ! $soloDesayuno)
        <table>
            <thead><tr><th>Día</th>@foreach ($tiposTicket as $t)<th class="n">{{ \App\Models\Producto::etiquetaTipo($t) }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($dias as $d)
                    <tr>
                        <td>{{ $d['dia']->translatedFormat('D d/m') }}</td>
                        @foreach ($tiposTicket as $t)
                            <td class="n">{{ isset($d['tipos'][$t]) ? $d['tipos'][$t]['regimen'] + $d['tipos'][$t]['adicionales'] : '' }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @elseif ($dias !== [])
        <table>
            <thead><tr><th>Día</th><th class="n">Incluidos</th><th class="n">Adicionales</th></tr></thead>
            <tbody>
                @foreach ($dias as $d)
                    <tr>
                        <td>{{ $d['dia']->translatedFormat('D d/m') }}</td>
                        <td class="n">{{ $d['regimen'] }}</td>
                        <td class="n">{{ $d['adicionales'] ?: '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($tarjeta->esManual())
        <p class="centro grande">{{ \App\Models\Producto::nombreTipo(\App\Support\Tarjetas\CupoHabitacion::tipoManual($tarjeta), (int) $tarjeta->cantidad) }} {{ $tarjeta->modo_cantidad === \App\Models\Tarjeta::POR_DIA ? 'por día' : 'en total' }}</p>
        <p class="nota">Presente este ticket en el restaurante.<br>{{ $tarjeta->modo_cantidad === \App\Models\Tarjeta::POR_DIA ? 'Lo no tomado en el día no se acumula.' : 'Puede usarlos cualquier día de la vigencia.' }}</p>
    @else
        <p class="nota">Presente este ticket en el restaurante.<br>{{ $soloDesayuno ? 'El desayuno incluido' : 'Lo incluido' }} no tomado en su día no se acumula; los adicionales valen hasta la salida.</p>
    @endif
    <div class="acciones"><button type="button" data-imprimir>Imprimir</button></div>
    <script nonce="{{ Vite::cspNonce() }}">
        document.querySelector('[data-imprimir]').addEventListener('click', () => window.print());
        window.addEventListener('load', () => window.print());
    </script>
</body>
</html>
