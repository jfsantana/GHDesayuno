@php $d = fn ($v) => \App\Support\Dinero::formato($v); @endphp
@if ($reverso)
Se revirtió el cierre de pago de {{ $cierre->restaurante->nombre }}, {{ $cierre->dias() }}.

Motivo: {{ $cierre->motivo_reverso }}
Esos días vuelven a quedar abiertos: el cierre anterior ya no vale. Cuando se cierre de nuevo llegará otro correo.
@else
Se inició el proceso de pago de este periodo.

Restaurante: {{ $cierre->restaurante->nombre }}
Días: {{ $cierre->dias() }}
Desayunos: {{ $cierre->desayunos }}
Total: USD {{ $d($cierre->total_usd) }}
Tasa acordada: {{ number_format((float) $cierre->tasa_acordada, 4, ',', '.') }} · Equivalente: Bs. {{ $d($cierre->total_bs) }}
@endif

Adjunto va el reporte del cierre en PDF.
Este correo lo envía el sistema de Desayunos de {{ $hotel?->nombre }}. No lo respondas.
