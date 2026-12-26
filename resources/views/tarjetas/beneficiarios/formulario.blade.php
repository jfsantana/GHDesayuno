{{-- Alta y edición de un beneficiario. El contacto se ve enmascarado: vacío no lo cambia. --}}
@php
    use App\Models\Beneficiario;
    $nuevo = ! $beneficiario->exists;
@endphp
<x-layouts.app :titulo="$nuevo ? 'Nuevo beneficiario' : 'Editar beneficiario'">
    <x-encabezado :titulo="$nuevo ? 'Nuevo beneficiario' : 'Editar beneficiario'" />

    <form method="POST" action="{{ $nuevo ? route($ruta.'.beneficiarios.store') : route($ruta.'.beneficiarios.update', $beneficiario) }}" class="panel max-w-2xl space-y-5">
        @csrf
        @unless ($nuevo)
            @method('PUT')
        @endunless

        <x-entrada nombre="nombre" etiqueta="Nombre y apellido" :valor="$beneficiario->nombre" maxlength="150" required />

        <x-campo nombre="tipo" etiqueta="Tipo" :ayuda="count($tipos) > 1 ? 'Trabajador: tickets de personal interno. Externo: cortesía y contingencia.' : 'Externo: cortesía y contingencia.'">
            <select id="tipo" name="tipo" class="campo" required>
                @foreach ($tipos as $valor => $texto)
                    <option value="{{ $valor }}" @selected(old('tipo', $beneficiario->tipo) === $valor)>{{ $texto }}</option>
                @endforeach
            </select>
        </x-campo>

        <x-entrada nombre="documento" etiqueta="Documento" :valor="$beneficiario->documento" maxlength="30" ayuda="Opcional." />

        <div class="grid gap-4 sm:grid-cols-2">
            <x-entrada nombre="correo" etiqueta="Correo" type="email" maxlength="255" autocomplete="off"
                       :ayuda="$nuevo ? 'Opcional.' : 'Actual: '.($beneficiario->correoEnmascarado() ?? 'ninguno').'. Vacío: no cambia.'" />
            <x-entrada nombre="telefono" etiqueta="Teléfono (WhatsApp)" type="tel" inputmode="tel" maxlength="30" autocomplete="off"
                       :ayuda="$nuevo ? 'Con código de país. Opcional.' : 'Actual: '.($beneficiario->telefonoEnmascarado() ?? 'ninguno').'. Vacío: no cambia.'" />
        </div>

        @unless ($nuevo)
            <x-interruptor nombre="activo" etiqueta="Activo" :marcado="$beneficiario->activo" ayuda="Si lo desactivas, ya no se le pueden crear tickets. Nunca se borra." />
        @endunless

        <x-acciones-formulario :cancelar="route($ruta.'.beneficiarios.index')" />
    </form>
</x-layouts.app>
