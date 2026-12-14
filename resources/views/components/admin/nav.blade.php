@props(['empresa'])

@php $usuario = auth()->user(); @endphp

@if ($usuario->rol === 'superadmin')
    <a href="{{ route('admin.empresas.index') }}" class="flex min-h-12 items-center justify-between gap-3 rounded-2xl border-2 border-dashed border-stone-400 bg-white px-4 py-2">
        <span class="min-w-0 text-sm font-bold wrap-break-word text-stone-700">
            {{ $empresa ? 'Administrando: '.$empresa->nombre : 'Ninguna iglesia elegida' }}
        </span>
        <span class="shrink-0 text-sm font-extrabold underline">Cambiar</span>
    </a>
@endif

<nav aria-label="Administración" class="grid grid-cols-3 gap-1 sm:grid-cols-6 rounded-2xl border border-stone-200 bg-white p-1.5 shadow-sm">
    @foreach (\App\Support\Menu::administracion($usuario) as $opcion)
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
