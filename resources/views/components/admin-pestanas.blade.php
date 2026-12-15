{{-- Pestañas de la administración del hotel. --}}
<nav aria-label="Administración" class="grid grid-cols-4 gap-1 rounded-2xl border border-stone-200 bg-white p-1.5 shadow-sm sm:grid-cols-7">
    @foreach (\App\Support\Menu::administracion() as $opcion)
        <a href="{{ route($opcion['ruta']) }}"
           @class([
               'flex min-h-14 min-w-0 flex-col items-center justify-center gap-1 rounded-xl text-xs font-extrabold sm:text-sm lg:flex-row lg:gap-2',
               'bg-acento text-acento-contraste' => request()->routeIs($opcion['activo']),
               'text-stone-700 hover:bg-stone-100 active:bg-stone-100' => ! request()->routeIs($opcion['activo']),
           ])
           @if (request()->routeIs($opcion['activo'])) aria-current="page" @endif>
            <x-icono :nombre="$opcion['icono']" class="size-5" />
            <span class="max-w-full truncate">{{ $opcion['texto'] }}</span>
        </a>
    @endforeach
</nav>
