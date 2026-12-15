{!! $datos['hotel'] !!}

Hola, {!! $datos['titular'] !!}:

Esta es su tarjeta de desayuno. Muéstrala en el restaurante del hotel que prefieras.

Código de la tarjeta: {!! $datos['codigo'] !!}
Vigencia: {!! $datos['vigencia'] !!}
@if ($datos['por_dia'] > 0)
Desayunos por día: {!! $datos['por_dia'] !!}
@endif
@if ($datos['horario'])
Horario del desayuno: {!! $datos['horario'] !!}
@endif
El desayuno no tomado en el día no se acumula.
@if ($datos['mensaje'])

{!! $datos['mensaje'] !!}
@endif

Ver mi tarjeta: {!! $datos['url'] !!}
