{{-- Pantalla provisional de cada rol hasta que se construya en su fase. --}}
<x-layouts.app :titulo="$titulo">
    <x-encabezado :titulo="$titulo" />

    <section class="panel space-y-2">
        <p class="font-semibold text-stone-700">Esta pantalla se habilita en la fase {{ $fase }} del desarrollo.</p>
    </section>
</x-layouts.app>
