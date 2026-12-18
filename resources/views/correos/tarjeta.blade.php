{{-- Correo con la tarjeta de desayuno (SPEC §4). Estilos en línea para Gmail y Outlook. Sin reserva, teléfono ni correo. --}}
<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Su tarjeta de desayuno</title></head>
<body style="margin:0;padding:0;background:#fdf8ef;font-family:Arial,Helvetica,sans-serif;color:#1c1917;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fdf8ef;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:16px;border:1px solid #e7e5e4;">
    <tr><td style="padding:24px 24px 8px;text-align:center;">
        <p style="margin:0;font-size:22px;font-weight:bold;">{{ $datos['hotel'] }}</p>
        <p style="margin:12px 0 0;font-size:16px;">Hola, {{ $datos['titular'] }}:</p>
        @if ($datos['actualizado'])
            <p style="margin:8px 0 0;font-size:16px;"><strong>Sus desayunos se actualizaron.</strong> El código es el mismo.</p>
        @endif
        <p style="margin:8px 0 0;font-size:16px;">Esta es la tarjeta de desayuno de su habitación. Muéstrala en el restaurante del hotel que prefieras.</p>
    </td></tr>
    <tr><td style="padding:16px 24px;text-align:center;">
        <img src="{{ $message->embedData($qr, 'tarjeta-desayuno.png', 'image/png') }}" width="220" height="220" alt="Código QR de la tarjeta {{ $datos['codigo'] }}" style="display:block;margin:0 auto;border:0;">
        <p style="margin:12px 0 0;font-size:13px;color:#57534e;">Código de la tarjeta</p>
        <p style="margin:4px 0 0;font-family:'Courier New',monospace;font-size:30px;font-weight:bold;letter-spacing:6px;">{{ $datos['codigo'] }}</p>
    </td></tr>
    <tr><td style="padding:8px 24px 16px;font-size:15px;line-height:1.6;">
        <p style="margin:0;"><strong>Vigencia:</strong> {{ $datos['vigencia'] }}</p>
        @foreach ($datos['comidas'] ?? [] as $c)
            @if ($c['por_dia'] > 0)
                <p style="margin:0;"><strong>{{ $c['plural'] }} por día:</strong> {{ $c['por_dia'] }}</p>
            @endif
            @if ($c['horario'])
                <p style="margin:0;"><strong>Horario {{ $c['del'] }}:</strong> {{ $c['horario'] }}</p>
            @endif
            @if ($c['adicionales'] > 0)
                <p style="margin:0;"><strong>{{ $c['plural'] }} adicionales:</strong> {{ $c['adicionales'] }}, para usar hasta la salida</p>
            @endif
            @if ($c['total'] > 0)
                <p style="margin:0;"><strong>{{ $c['plural'] }}:</strong> {{ $c['total'] }} en total, para usar cualquier día de la vigencia</p>
            @endif
        @endforeach
        @if (collect($datos['comidas'] ?? [])->sum('por_dia') > 0)
            <p style="margin:8px 0 0;color:#57534e;">{{ \App\Support\Envios\MensajeTarjeta::noSeAcumula($datos) }}</p>
        @endif
        @if ($datos['mensaje'])
            <p style="margin:12px 0 0;">{!! nl2br(e($datos['mensaje'])) !!}</p>
        @endif
    </td></tr>
    <tr><td style="padding:0 24px 24px;text-align:center;">
        <a href="{{ $datos['url'] }}" style="display:inline-block;background:#1d4ed8;color:#ffffff;text-decoration:none;font-weight:bold;padding:14px 28px;border-radius:12px;">Ver mi tarjeta</a>
        <p style="margin:12px 0 0;font-size:12px;color:#78716c;">Allí verá los desayunos de hoy, los entregados y los pendientes.</p>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
