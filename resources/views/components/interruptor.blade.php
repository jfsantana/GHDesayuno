@props(['nombre', 'etiqueta', 'marcado' => false, 'ayuda' => null])

<label class="flex min-h-14 cursor-pointer items-center gap-3 rounded-xl border-2 border-stone-300 bg-white px-4 py-2">
    {{-- Tras un error de validación se respeta lo que la persona había marcado. --}}
    <input type="checkbox" name="{{ $nombre }}" value="1" {{ $attributes->class('size-6 shrink-0 accent-marca') }}
           @checked(session()->hasOldInput() ? old($nombre) : $marcado)>
    <span>
        <span class="block font-bold">{{ $etiqueta }}</span>
        @if ($ayuda)
            <span class="block text-sm font-semibold text-stone-600">{{ $ayuda }}</span>
        @endif
    </span>
</label>
