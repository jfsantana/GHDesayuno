@php $nuevo = ! $tipo->exists; @endphp

<x-layouts.app :titulo="$nuevo ? 'Nuevo tipo de comida' : 'Editar tipo de comida'">
    <x-encabezado :titulo="$nuevo ? 'Nuevo tipo de comida' : 'Editar: '.$tipo->nombre" />

    <form method="POST" action="{{ $nuevo ? route('admin.tipos-comida.store') : route('admin.tipos-comida.update', $tipo) }}" class="panel max-w-2xl space-y-5">
        @csrf
        @unless ($nuevo)
            @method('PUT')
        @endunless

        @if ($nuevo)
            <x-entrada nombre="codigo" etiqueta="Código" maxlength="20" required autocapitalize="characters" ayuda="En mayúsculas y sin espacios (ej. MERIENDA). No se cambia después." />
        @else
            <p class="font-semibold text-stone-700">Código: <span class="font-mono">{{ $tipo->codigo }}</span> · {{ $tipo->regimen ? 'Viene del régimen ('.mb_strtolower($tipo->regimen).')' : 'Solo por consumos' }}</p>
        @endif

        <div class="grid gap-4 sm:grid-cols-3">
            <x-entrada nombre="nombre" etiqueta="Nombre" :valor="$tipo->nombre" maxlength="40" required ayuda="Ej. Merienda" />
            <x-entrada nombre="singular" etiqueta="En singular" :valor="$tipo->singular" maxlength="40" required ayuda="Para los mensajes: «1 merienda»." />
            <x-entrada nombre="plural" etiqueta="En plural" :valor="$tipo->plural" maxlength="40" required ayuda="«3 meriendas»." />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-entrada nombre="inicio" etiqueta="Hora de inicio" type="time" :valor="$tipo->inicio" required ayuda="Es el mismo todos los días." />
            <x-entrada nombre="cierre" etiqueta="Hora de cierre" type="time" :valor="$tipo->cierre" required ayuda="Después de esta hora el restaurante no puede entregar este tipo." />
            <x-entrada nombre="letra" etiqueta="Letra en la planilla de contingencia" :valor="$tipo->letra" maxlength="1" required autocapitalize="characters" />
            <x-entrada nombre="orden" etiqueta="Orden en el día" type="number" min="1" max="99" :valor="$tipo->orden" required />
        </div>

        @if ($nuevo)
            <x-campo nombre="regimen" etiqueta="¿Viene del régimen del ICG?" ayuda="El régimen solo marca desayuno, almuerzo y cena, y ya tienen su tipo. Un tipo nuevo normalmente solo llega por consumos.">
                <select id="regimen" name="regimen" class="campo">
                    <option value="">No: solo por artículos de consumo</option>
                    @foreach (\App\Models\TipoComida::REGIMENES as $marca)
                        <option value="{{ $marca }}" @selected(old('regimen') === $marca)>Sí, la marca {{ mb_strtolower($marca) }}</option>
                    @endforeach
                </select>
            </x-campo>
        @endif

        <x-interruptor nombre="femenino" etiqueta="El nombre es femenino" :marcado="$tipo->femenino" ayuda="Para decir «de la cena» en vez de «del almuerzo»." />
        <x-interruptor nombre="activo" etiqueta="Activo" :marcado="$tipo->activo" ayuda="Inactivo: no se venden ni se entregan comidas de este tipo." />

        <x-acciones-formulario :cancelar="route('admin.tipos-comida.index')" />
    </form>
</x-layouts.app>
