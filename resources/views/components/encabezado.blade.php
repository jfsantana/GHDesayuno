@props(['titulo', 'subtitulo' => null])

<div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="min-w-0">
        <h1 class="text-2xl font-extrabold wrap-break-word">{{ $titulo }}</h1>
        @if ($subtitulo)
            <p class="font-semibold wrap-break-word text-stone-600">{{ $subtitulo }}</p>
        @endif
    </div>

    {{ $slot }}
</div>
