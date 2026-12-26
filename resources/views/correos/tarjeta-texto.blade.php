{!! $datos['hotel'] !!}

Hola, {!! $datos['titular'] !!}:
@if ($datos['actualizado'])

Sus desayunos se actualizaron. El código es el mismo.
@endif

Esta es la tarjeta de desayuno de su habitación. Muéstrala en el restaurante del hotel que prefieras.

Código de la tarjeta: {!! $datos['codigo'] !!}
Vigencia: {!! $datos['vigencia'] !!}
@foreach ($datos['comidas'] ?? [] as $c)
@if ($c['por_dia'] > 0)
{!! $c['plural'] !!} por día: {!! $c['por_dia'] !!}
@endif
@if ($c['horario'])
Horario {!! $c['del'] !!}: {!! $c['horario'] !!}
@endif
@if ($c['adicionales'] > 0)
{!! $c['plural'] !!} adicionales: {!! $c['adicionales'] !!}, para usar hasta la salida
@endif
@if ($c['total'] > 0)
{!! $c['plural'] !!}: {!! $c['total'] !!} en total, para usar cualquier día de la vigencia
@endif
@endforeach
@if (collect($datos['comidas'] ?? [])->sum('por_dia') > 0)
{!! \App\Support\Envios\MensajeTarjeta::noSeAcumula($datos) !!}
@endif
@if ($datos['mensaje'])

{!! $datos['mensaje'] !!}
@endif

Ver mi tarjeta: {!! $datos['url'] !!}
