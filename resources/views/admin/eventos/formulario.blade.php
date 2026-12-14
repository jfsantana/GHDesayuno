@php
    $nuevo = ! $evento->exists;
    $tasa = $evento->tasa_cambio !== null && (float) $evento->tasa_cambio !== 1.0 ? $evento->tasa_cambio : null;
@endphp

<x-layouts.app :titulo="$nuevo ? 'Nuevo evento' : 'Editar evento'">
    <x-admin.encabezado :titulo="$nuevo ? 'Nuevo evento' : 'Editar evento'" />

    <form method="POST" action="{{ $nuevo ? route('admin.eventos.store') : route('admin.eventos.update', $evento) }}" class="panel max-w-2xl space-y-5">
        @csrf
        @unless ($nuevo)
            @method('PUT')
        @endunless

        <x-entrada nombre="nombre" etiqueta="Nombre del evento" :valor="$evento->nombre" placeholder="Ej. Bazar Navideño" maxlength="255" required />

        <x-entrada nombre="fecha_evento" etiqueta="Fecha" type="date" :valor="$evento->fecha_evento?->format('Y-m-d')" required />

        <x-entrada nombre="fecha_vencimiento" etiqueta="Vencimiento de las tarjetas (opcional)" type="datetime-local" class="min-w-0"
                   :valor="$evento->fecha_vencimiento?->format('Y-m-d\TH:i')"
                   ayuda="Al pasar esa fecha y hora, las tarjetas de este evento dejan de ser válidas: no se podrán activar, recargar ni canjear. Déjalo vacío si no deben vencer." />

        <x-entrada nombre="tasa_cambio" etiqueta="Tasa de cambio (opcional)" :valor="$tasa" inputmode="decimal" placeholder="Ej. 40,00"
                   ayuda="Cuánta moneda local equivale a 1 del precio. Déjala vacía si no necesitas conversión." />

        <x-acciones-formulario :cancelar="route('admin.eventos.index')" />
    </form>
</x-layouts.app>
