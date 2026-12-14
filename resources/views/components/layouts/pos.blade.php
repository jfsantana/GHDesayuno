{{--
    Pantalla de trabajo a pantalla completa: encabezado compacto, sin barra inferior,
    para dejar todo el alto a la operación.
--}}
{{-- `espacioInferior`: la pantalla tiene una barra fija abajo y el pie no debe quedar tapado. --}}
@props(['titulo', 'espacioInferior' => false])

@php $usuario = auth()->user(); @endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<x-layouts.head :marca="$marca" :titulo="$titulo" />
<body class="min-h-dvh bg-amber-50/40 font-sans text-stone-900 antialiased">
    <header class="sticky top-0 z-20 border-b border-stone-200 bg-white shadow-sm shadow-stone-900/5">
        <div class="h-1.5 bg-linear-to-r from-marca to-acento"></div>

        <div class="mx-auto flex max-w-5xl items-center gap-2 px-3 py-2">
            {{-- Tocar el nombre recarga la pantalla de trabajo actual. --}}
            <a href="{{ url()->current() }}" class="flex min-h-12 min-w-0 flex-1 items-center gap-2">
                <x-logo-empresa :marca="$marca" class="size-11 text-base" />

                <span class="min-w-0">
                    <span class="block truncate text-base leading-tight font-extrabold">{{ $marca->evento?->nombre ?? 'Sin evento activo' }}</span>
                    <span class="block truncate text-xs font-bold text-stone-600">{{ $marca->nombre }} · {{ $usuario->name }}</span>
                </span>
            </a>

            @if (in_array($usuario->rol, ['admin', 'superadmin'], true))
                <a href="{{ route('admin.dashboard') }}" class="btn btn-secundario min-w-12 px-3">
                    <x-icono nombre="panel" class="size-5" />
                    <span class="sr-only sm:not-sr-only">Panel</span>
                </a>
            @endif

            <form method="POST" action="{{ route('logout') }}" data-confirmar="¿Quieres cerrar tu sesión?">
                @csrf
                <button type="submit" class="btn btn-secundario min-w-12 px-3 text-red-700">
                    <x-icono nombre="salir" class="size-5" />
                    <span class="sr-only sm:not-sr-only">Salir</span>
                </button>
            </form>
        </div>

        {{ $barra ?? '' }}
    </header>

    <main class="mx-auto w-full max-w-5xl space-y-3 px-3 pt-3">
        <x-alertas />

        {{ $slot }}
    </main>

    <x-venecode.pie @class(['px-3 pt-2', 'pb-52' => $espacioInferior, 'pb-3' => ! $espacioInferior]) />
</body>
</html>
