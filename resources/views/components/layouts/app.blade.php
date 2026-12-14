@props(['titulo'])

@php
    $usuario = auth()->user();
    $menu = \App\Support\Menu::para($usuario);
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<x-layouts.head :marca="$marca" :titulo="$titulo" />
<body class="min-h-dvh bg-amber-50/40 font-sans text-stone-900 antialiased">
    <header class="sticky top-0 z-30 border-b border-stone-200 bg-white shadow-sm shadow-stone-900/5">
        <div class="h-1.5 bg-linear-to-r from-marca to-acento"></div>

        <div class="mx-auto flex max-w-5xl items-center gap-3 px-4 py-2.5">
            <a href="{{ route($usuario->rutaInicio()) }}" class="flex min-h-12 min-w-0 flex-1 items-center gap-3">
                <x-logo-empresa :marca="$marca" class="size-12 text-lg" />

                <span class="min-w-0">
                    <span class="block truncate text-base leading-tight font-extrabold sm:text-lg">{{ $marca->nombre }}</span>
                    <span class="block truncate text-sm font-semibold text-stone-600">
                        {{ $marca->evento?->nombre ?? 'Sin evento activo' }}
                    </span>
                </span>
            </a>

            {{-- Navegación en tablet y escritorio --}}
            <nav aria-label="Principal" class="hidden items-center gap-2 md:flex">
                @foreach ($menu as $opcion)
                    <a href="{{ route($opcion['ruta']) }}"
                       @class(['btn px-4', 'btn-primario' => request()->routeIs($opcion['activo']), 'btn-secundario' => ! request()->routeIs($opcion['activo'])])
                       @if (request()->routeIs($opcion['activo'])) aria-current="page" @endif>
                        <x-icono :nombre="$opcion['icono']" class="size-5" />
                        {{ $opcion['texto'] }}
                    </a>
                @endforeach

                <form method="POST" action="{{ route('logout') }}" data-confirmar="¿Quieres cerrar tu sesión?">
                    @csrf
                    <button type="submit" class="btn btn-secundario px-4 text-red-700">
                        <x-icono nombre="salir" class="size-5" />
                        Salir
                    </button>
                </form>
            </nav>
        </div>
    </header>

    <main class="mx-auto w-full max-w-5xl space-y-4 px-4 pt-4 pb-32 md:pt-6 md:pb-12">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="min-w-0 text-sm font-bold wrap-break-word text-stone-700">{{ $usuario->name }}</p>
            <p class="rounded-full border border-stone-300 bg-white px-3 py-1 text-sm font-extrabold text-stone-800">
                {{ $usuario->etiquetaRol() }}
            </p>
        </div>

        @if (request()->routeIs('admin.*'))
            <x-admin.nav :empresa="$marca->empresa" />
        @endif

        <x-alertas />

        {{ $slot }}

        <x-venecode.pie />
    </main>

    {{-- Barra inferior en celulares, al alcance del pulgar --}}
    <nav aria-label="Principal" class="fixed inset-x-0 bottom-0 z-30 border-t border-stone-300 bg-white pb-[env(safe-area-inset-bottom)] shadow-[0_-4px_12px_rgb(28_25_23/0.08)] md:hidden">
        <div class="mx-auto flex max-w-md gap-2 p-2">
            @foreach ($menu as $opcion)
                <a href="{{ route($opcion['ruta']) }}"
                   @class([
                       'flex min-h-14 flex-1 flex-col items-center justify-center gap-0.5 rounded-xl text-sm font-extrabold',
                       'bg-marca text-marca-contraste' => request()->routeIs($opcion['activo']),
                       'text-stone-700 active:bg-stone-100' => ! request()->routeIs($opcion['activo']),
                   ])
                   @if (request()->routeIs($opcion['activo'])) aria-current="page" @endif>
                    <x-icono :nombre="$opcion['icono']" class="size-6" />
                    {{ $opcion['texto'] }}
                </a>
            @endforeach

            <form method="POST" action="{{ route('logout') }}" class="flex flex-1" data-confirmar="¿Quieres cerrar tu sesión?">
                @csrf
                <button type="submit" class="flex min-h-14 w-full cursor-pointer flex-col items-center justify-center gap-0.5 rounded-xl text-sm font-extrabold text-red-700 active:bg-red-50">
                    <x-icono nombre="salir" class="size-6" />
                    Salir
                </button>
            </form>
        </div>
    </nav>
</body>
</html>
