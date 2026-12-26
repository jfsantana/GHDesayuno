@php $d = fn ($v) => \App\Support\Dinero::formato($v); @endphp
Se registró un ajuste de cuadre.

Restaurante: {{ $ajuste->restaurante->nombre }}
Día: {{ $ajuste->dia->format('d/m/Y') }}
Monto: USD {{ $d($ajuste->monto_usd) }}
Motivo: {{ $ajuste->motivo }}
Lo hizo: {{ $ajuste->creador?->name }}, el {{ $ajuste->created_at?->format('d/m/Y H:i') }}

Este correo lo envía el sistema de Desayunos de {{ $hotel->nombre }}. No lo respondas.
