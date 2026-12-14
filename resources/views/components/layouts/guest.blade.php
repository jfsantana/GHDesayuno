@props(['titulo' => 'Acceso'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<x-layouts.head :marca="$marca" :titulo="$titulo" />
<body class="min-h-dvh bg-amber-50/40 font-sans text-stone-900 antialiased">
    <div class="h-2 bg-linear-to-r from-marca to-acento"></div>

    <main class="mx-auto flex w-full max-w-md flex-col gap-5 px-4 pt-6 pb-10 sm:pt-10">
        <header class="flex flex-col items-center text-center">
            <x-logo-empresa :marca="$marca" class="size-24 text-3xl shadow-md" />

            <h1 class="mt-4 text-2xl font-extrabold text-balance sm:text-3xl">{{ $marca->nombre }}</h1>

            @if ($marca->evento)
                <p class="mt-2 rounded-full bg-acento px-4 py-1.5 text-sm font-extrabold text-acento-contraste">
                    {{ $marca->evento->nombre }}
                </p>
            @endif
        </header>

        {{ $slot }}

        <x-venecode.pie />
    </main>
</body>
</html>
