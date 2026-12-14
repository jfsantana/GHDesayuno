{{-- Guirnalda decorativa con los colores de la empresa. --}}
@php $total = 13; @endphp

<div {{ $attributes->class('relative') }} aria-hidden="true">
    <div class="h-2 bg-linear-to-r from-marca via-acento to-marca"></div>

    <div class="mx-auto flex h-14 max-w-xl items-start justify-center gap-1 overflow-hidden px-1">
        @for ($i = 0; $i < $total; $i++)
            @php
                // Más abajo en el centro, como una cuerda que cuelga.
                $caida = round(10 * (1 - (($i - ($total - 1) / 2) / (($total - 1) / 2)) ** 2), 1);
            @endphp
            <span class="flex-1 drop-shadow-sm" style="transform: translateY({{ $caida }}px)">
                <span @class(['block h-9 [clip-path:polygon(0_0,100%_0,50%_100%)]', 'bg-marca' => $i % 2 === 0, 'bg-acento' => $i % 2 === 1])></span>
            </span>
        @endfor
    </div>
</div>
