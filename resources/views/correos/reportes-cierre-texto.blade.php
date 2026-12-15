Reportes del cierre {{ $periodo->codigo }} · Desayunos {{ $hotel->nombre }}

El periodo {{ $periodo->codigo }} se cerró automáticamente el {{ $periodo->cerrado_en?->format('d/m/Y H:i') }}.
@if ($totales)
Desayunos entregados: {{ $totales->desayunos }}
Total a pagar a los restaurantes: USD {{ number_format((float) $totales->total_usd, 2, ',', '.') }} · Bs {{ number_format((float) $totales->total_bs, 2, ',', '.') }}
@endif

Adjuntos: la conciliación completa, la de cantidades y la de dinero del hotel, y el consolidado de cada restaurante.
El detalle de cada restaurante, con día, hora y quién escaneó, se descarga desde el sistema.

Este correo lo envía el sistema de Desayunos. No lo respondas.
