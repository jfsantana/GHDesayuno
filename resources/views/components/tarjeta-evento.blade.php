@props(['evento'])

@if ($evento)
    <section class="panel flex items-center gap-4">
        <span class="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-acento text-acento-contraste">
            <x-icono nombre="evento" class="size-7" />
        </span>
        <div class="min-w-0">
            <p class="text-sm font-bold text-stone-600">Evento activo</p>
            <p class="text-lg leading-tight font-extrabold wrap-break-word">{{ $evento->nombre }}</p>
            <p class="text-sm font-semibold text-stone-700 first-letter:uppercase">
                {{ $evento->fecha_evento->isoFormat('dddd D [de] MMMM [de] YYYY') }}
            </p>
        </div>
    </section>
@else
    <section class="panel border-2 border-amber-500 bg-amber-100">
        <p class="font-extrabold text-amber-950">No hay un evento activo.</p>
        <p class="font-semibold text-amber-950">Un administrador debe activar un evento para comenzar.</p>
    </section>
@endif
