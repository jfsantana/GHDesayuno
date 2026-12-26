{{-- Planilla de contingencia (SPEC §9b, DECISIONES §2.21). En blanco: sin datos de huéspedes. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Planilla de contingencia</title>
    <style>
        @page { margin: 18mm 14mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #1c1917; }
        h1 { font-size: 15pt; margin: 0 0 4pt; }
        .datos { margin: 0 0 8pt; }
        .datos td { padding: 2pt 10pt 2pt 0; }
        .nota { font-size: 8.5pt; margin: 0 0 8pt; }
        table.planilla { width: 100%; border-collapse: collapse; }
        table.planilla th, table.planilla td { border: 1px solid #57534e; padding: 0 4pt; height: 20pt; }
        table.planilla th { background: #e7e5e4; font-size: 9pt; height: 16pt; }
        .n { width: 6%; text-align: center; color: #78716c; }
        .firma { margin-top: 16pt; }
    </style>
</head>
<body>
    <h1>Planilla de contingencia · Comidas</h1>
    <table class="datos">
        <tr><td><strong>Hotel:</strong> {{ $hotel?->nombre }}</td><td><strong>Restaurante:</strong> {{ $restaurante?->nombre }}</td></tr>
        <tr><td colspan="2"><strong>Horarios:</strong>
            {{ collect($hotel?->tiposConHorario() ?? [])->map(fn ($t) => \App\Models\Producto::etiquetaTipo($t).' '.$hotel->textoHorario($t).' ('.\App\Models\Producto::letra($t).')')->implode(' · ') }}
        </td></tr>
    </table>
    <p class="nota">
        Úsela solo si el sistema no responde. Anote cada entrega con el código de 6 caracteres de la tarjeta (el huésped lo tiene en su correo o WhatsApp) y la letra de la comida.
        El administrativo del restaurante debe cargar esta planilla en el sistema dentro de las 48 horas. Lo que no se cargue o no se apruebe no se paga.
    </p>
    <table class="planilla">
        <thead>
            <tr><th class="n">#</th><th style="width:16%">Fecha</th><th style="width:12%">Hora</th><th style="width:20%">Código de la tarjeta</th><th style="width:9%">Comida</th><th style="width:10%">Cantidad</th><th>Firma del cajero</th></tr>
        </thead>
        <tbody>
            @for ($i = 1; $i <= $filas; $i++)
                <tr><td class="n">{{ $i }}</td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
            @endfor
        </tbody>
    </table>
    <p class="firma">Revisado por: ______________________________ &nbsp;&nbsp; Fecha de carga: ______________</p>
</body>
</html>
