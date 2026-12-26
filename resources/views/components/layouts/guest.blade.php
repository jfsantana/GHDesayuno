@props(['titulo' => 'Acceso', 'fondo' => false])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<x-layouts.head :marca="$marca" :titulo="$titulo" />
@if ($fondo)
    {{-- Acceso: foto del hotel de fondo y una sola tarjeta centrada, que cabe en una pantalla de PC sin desplazarse. --}}
    <body class="min-h-dvh bg-stone-900 bg-cover bg-center font-sans text-stone-900 antialiased"
          style="background-image: linear-gradient(rgb(28 25 23 / .35), rgb(28 25 23 / .55)), url('{{ asset('img/login-fondo.png') }}')">
        <main class="mx-auto flex min-h-dvh w-full max-w-md flex-col justify-center gap-3 px-4 py-6">
            <div class="rounded-3xl bg-white/95 p-5 shadow-2xl backdrop-blur-sm sm:p-6">
                <header class="flex flex-col items-center text-center">
                    <x-logo-empresa :marca="$marca" class="size-16 text-2xl shadow-md md:size-20" />

                    <h1 class="mt-3 text-xl font-extrabold text-balance sm:text-2xl">{{ $marca->nombre }}</h1>
                </header>

                <div class="mt-4 space-y-3">
                    {{ $slot }}
                </div>

                <div class="mt-4">
                    <x-venecode.pie />
                </div>
            </div>
        </main>
    </body>
@else
    <body class="min-h-dvh bg-amber-50/40 font-sans text-stone-900 antialiased">
        <div class="h-2 bg-linear-to-r from-marca to-acento"></div>

        <main class="mx-auto flex w-full max-w-md flex-col gap-5 px-4 pt-6 pb-10 sm:pt-10">
            <header class="flex flex-col items-center text-center">
                <x-logo-empresa :marca="$marca" class="size-24 text-3xl shadow-md" />

                <h1 class="mt-4 text-2xl font-extrabold text-balance sm:text-3xl">{{ $marca->nombre }}</h1>

            </header>

            {{ $slot }}

            <x-venecode.pie />
        </main>
    </body>
@endif
</html>
