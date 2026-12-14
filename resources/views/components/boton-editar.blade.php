@props(['href', 'nombre'])

<a href="{{ $href }}" class="btn btn-secundario px-4">
    <x-icono nombre="editar" class="size-5" />
    Editar<span class="sr-only"> {{ $nombre }}</span>
</a>
