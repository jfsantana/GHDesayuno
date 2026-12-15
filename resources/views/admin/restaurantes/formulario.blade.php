@php $nuevo = ! $restaurante->exists; @endphp

<x-layouts.app :titulo="$nuevo ? 'Nuevo restaurante' : 'Editar restaurante'">
    <x-encabezado :titulo="$nuevo ? 'Nuevo restaurante' : 'Editar restaurante'" />

    <form method="POST" action="{{ $nuevo ? route('admin.restaurantes.store') : route('admin.restaurantes.update', $restaurante) }}" class="panel max-w-2xl space-y-5">
        @csrf
        @unless ($nuevo)
            @method('PUT')
        @endunless

        <x-entrada nombre="nombre" etiqueta="Nombre del restaurante" :valor="$restaurante->nombre" maxlength="120" required />
        <x-entrada nombre="empresa" etiqueta="Empresa (razón social)" :valor="$restaurante->empresa" maxlength="150" required />
        <x-entrada nombre="rif" etiqueta="RIF" :valor="$restaurante->rif" maxlength="20" required autocapitalize="characters" ayuda="Ej. J-12345678-9" />
        <x-entrada nombre="email" etiqueta="Correo" type="email" :valor="$restaurante->email" maxlength="255" required />

        <x-interruptor nombre="activo" etiqueta="Activo" :marcado="$restaurante->activo"
                       ayuda="Si lo desactivas, su personal ya no puede entrar ni entregar comidas." />

        <x-acciones-formulario :cancelar="route('admin.restaurantes.index')" />
    </form>
</x-layouts.app>
