@props(['marca'])

{{-- Logo de la empresa; si no hay logo (o no carga) se muestran sus iniciales. --}}
<span {{ $attributes->class('relative flex shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-white ring-2 ring-acento') }}>
    @if ($marca->logo)
        <img src="{{ $marca->logo }}" alt="Logo de {{ $marca->nombre }}" class="size-full object-contain p-1" data-logo>
    @endif

    <span class="flex size-full items-center justify-center bg-marca font-extrabold tracking-wide text-marca-contraste"
          role="img" aria-label="{{ $marca->nombre }}" @if ($marca->logo) hidden @endif>
        {{ $marca->iniciales }}
    </span>
</span>
