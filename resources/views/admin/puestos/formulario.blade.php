@php $nuevo = ! $puesto->exists; @endphp

<x-layouts.app :titulo="$nuevo ? 'Nuevo puesto' : 'Editar puesto'">
    <x-admin.encabezado :titulo="$nuevo ? 'Nuevo puesto' : 'Editar puesto'" :subtitulo="$evento->nombre" />

    <form method="POST" action="{{ $nuevo ? route('admin.puestos.store') : route('admin.puestos.update', $puesto) }}" class="panel max-w-2xl space-y-5">
        @csrf
        @unless ($nuevo)
            @method('PUT')
        @endunless

        <x-entrada nombre="nombre" etiqueta="Nombre del puesto" :valor="$puesto->nombre" placeholder="Ej. Puesto 1 - Comida" maxlength="255" required />

        <x-entrada nombre="ubicacion" etiqueta="Ubicación (opcional)" :valor="$puesto->ubicacion" placeholder="Ej. Patio central" maxlength="255" />

        <x-interruptor nombre="activo" etiqueta="Puesto activo" :marcado="$puesto->activo" />

        <x-acciones-formulario :cancelar="route('admin.puestos.index')" />
    </form>
</x-layouts.app>
