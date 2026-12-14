@props(['nombre', 'etiqueta', 'ayuda' => null])

<div {{ $attributes }}>
    <label for="{{ $nombre }}" class="etiqueta">{{ $etiqueta }}</label>

    {{ $slot }}

    @if ($ayuda)
        <p class="mt-1 text-sm font-semibold text-stone-600">{{ $ayuda }}</p>
    @endif

    @error($nombre)
        <p class="mt-1 text-sm font-bold text-red-700">{{ $message }}</p>
    @enderror
</div>
