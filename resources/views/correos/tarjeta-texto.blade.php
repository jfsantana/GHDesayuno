{!! $datos['hotel'] !!}

Hola, {!! $datos['titular'] !!}:
@if ($datos['actualizado'])

Sus desayunos se actualizaron. El código es el mismo.
@endif

Esta es la tarjeta de desayuno de su habitación. Muéstrala en el restaurante del hotel que prefieras.

Código de la tarjeta: {!! $datos['codigo'] !!}
Vigencia: {!! $datos['vigencia'] !!}
@if ($datos['por_dia'] > 0)
Desayunos por día: {!! $datos['por_dia'] !!}
@endif
@if ($datos['horario'])
Horario del desayuno: {!! $datos['horario'] !!}
@endif
@if ($datos['adicionales'] > 0)
Desayunos adicionales: {!! $datos['adicionales'] !!}, para usar hasta la salida
@endif
@if (($datos['total'] ?? 0) > 0)
Desayunos: {!! $datos['total'] !!} en total, para usar cualquier día de la vigencia
@endif
@if ($datos['por_dia'] > 0)
El desayuno incluido no tomado en el día no se acumula.
@endif
@if ($datos['mensaje'])

{!! $datos['mensaje'] !!}
@endif

Ver mi tarjeta: {!! $datos['url'] !!}
