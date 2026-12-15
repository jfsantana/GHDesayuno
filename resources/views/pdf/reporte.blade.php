{{-- Reporte del periodo en PDF: completo, sin paginar, con el total general al final (DECISIONES §2.23). --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ \App\Support\Reportes\Reporte::titulo($reporte->tipo) }} {{ $reporte->periodo->codigo }}</title>
    <style>
        @page { margin: 14mm 12mm; }
        body { font-family: Helvetica, sans-serif; font-size: 8.5pt; color: #1c1917; }
        h1 { font-size: 13pt; margin: 0 0 2pt; }
        h2 { font-size: 10pt; margin: 12pt 0 4pt; }
        .sub { margin: 0 0 8pt; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #a8a29e; padding: 2pt 4pt; }
        th { background: #e7e5e4; text-align: left; }
        .n { text-align: right; white-space: nowrap; }
        tr.total td { font-weight: bold; background: #f5f5f4; }
        .nota { font-size: 7.5pt; color: #57534e; margin: 2pt 0 0; }
    </style>
</head>
<body>
    <h1>{{ \App\Support\Reportes\Reporte::titulo($reporte->tipo) }} · periodo {{ $reporte->periodo->codigo }}</h1>
    <p class="sub">
        {{ $hotel?->nombre }}@if ($reporte->restaurante) · {{ $reporte->restaurante->nombre }}@endif
        · Cerrado el {{ $reporte->periodo->cerrado_en?->format('d/m/Y H:i') ?? '—' }} · Generado el {{ now()->format('d/m/Y H:i') }}
    </p>

    @include('reportes.tabla', ['columnas' => $reporte->columnas(), 'filas' => $filas->map(fn ($f) => $reporte->fila($f)), 'totales' => [$reporte->filaTotal('Total general del periodo', $total)], 'indice' => 2])

    @foreach ($secciones as $s)
        <h2>{{ $s['titulo'] }}</h2>
        @include('reportes.tabla', ['columnas' => $s['columnas'], 'filas' => $s['filas'], 'totales' => [], 'indice' => 1])
        @isset($s['nota']) <p class="nota">{{ $s['nota'] }}</p> @endisset
    @endforeach
</body>
</html>
