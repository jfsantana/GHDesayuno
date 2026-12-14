@props(['accion', 'nombre'])

<form method="POST" action="{{ $accion }}" data-confirmar="¿Eliminar «{{ $nombre }}»? Esta acción no se puede deshacer." {{ $attributes->class('flex') }}>
    @csrf
    @method('DELETE')
    <button type="submit" class="btn btn-peligro w-full px-4">
        <x-icono nombre="eliminar" class="size-5" />
        Eliminar<span class="sr-only"> {{ $nombre }}</span>
    </button>
</form>
