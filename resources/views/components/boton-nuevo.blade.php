@props(['href'])

<a href="{{ $href }}" class="btn btn-primario min-h-14 shrink-0 sm:min-h-12">
    <x-icono nombre="mas" class="size-5" />
    {{ $slot }}
</a>
