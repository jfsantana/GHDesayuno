@props(['icono', 'titulo'])

<section class="panel flex flex-col items-center py-10 text-center">
    <span class="flex size-16 items-center justify-center rounded-2xl bg-stone-100 text-stone-700">
        <x-icono :nombre="$icono" class="size-8" />
    </span>
    <h2 class="mt-4 text-xl font-extrabold">{{ $titulo }}</h2>
    <div class="mt-1 flex max-w-sm flex-col items-center gap-4 font-semibold text-stone-600">{{ $slot }}</div>
</section>
