@php $d = fn ($v) => \App\Support\Dinero::formato($v); @endphp
Desayunos de la semana {{ $semana->codigo }} · {{ $hotel->nombre }}

{{ $semana->descripcion() }}. Montos en USD, al costo que se paga a cada restaurante.

@foreach ($restaurantes as $r)
- {{ $r->restaurante }}: {{ $r->desayunos }} desayuno(s) · USD {{ $d($r->total_usd) }}{{ (float) $r->ajustes_usd != 0 ? ' (incluye ajustes por USD '.$d($r->ajustes_usd).')' : '' }}
@endforeach

Total de la semana: {{ $total->desayunos }} desayuno(s) · USD {{ $d($total->total_usd) }}

Este aviso es informativo: no cierra ni paga nada. El pago se cierra por restaurante desde el sistema.
Este correo lo envía el sistema de Desayunos. No lo respondas.
