@props(['nombre', 'etiqueta', 'valor' => null, 'ayuda' => null])

<x-campo :nombre="$nombre" :etiqueta="$etiqueta" :ayuda="$ayuda">
    <input id="{{ $nombre }}" name="{{ $nombre }}" value="{{ old($nombre, $valor) }}"
           @error($nombre) aria-invalid="true" @enderror
           {{ $attributes->merge(['type' => 'text'])->class('campo') }}>
</x-campo>
