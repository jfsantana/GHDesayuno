@php
    $vencido = (bool) $evento?->estaVencido();
    $operando = $puesto && ! $vencido;
    $datos = $operando ? [
        'urls' => [
            // __CODIGO__ se reemplaza en el navegador.
            'consultar' => route('puesto.consultar', '__CODIGO__'),
            'entregar' => route('puesto.entregar'),
            'acceso' => route('login'),
        ],
        'puesto' => $puesto->id,
        'alfabeto' => \App\Models\Tarjeta::ALFABETO,
        'librerias' => config('librerias'),
    ] : null;
@endphp

<x-layouts.pos titulo="Despacho">
    @if ($operando)
        <x-slot:barra>
            <div class="mx-auto max-w-5xl px-3 pb-2">
                <div class="flex items-center justify-between gap-3 rounded-2xl bg-marca px-4 py-2 text-marca-contraste">
                    <div class="min-w-0">
                        <p class="text-xs font-bold">Estás despachando en</p>
                        <h1 class="text-2xl leading-tight font-extrabold wrap-break-word">{{ $puesto->nombre }}</h1>
                        @if ($puesto->ubicacion)
                            <p class="text-sm font-semibold">{{ $puesto->ubicacion }}</p>
                        @endif
                    </div>
                    @if ($puedeElegir && $puestos->count() > 1)
                        <a href="{{ route('puesto.index') }}" class="btn shrink-0 bg-white px-3 text-stone-900">Cambiar</a>
                    @endif
                </div>
            </div>
        </x-slot:barra>
    @endif

    @if ($vencido)
        <section role="alert" class="panel mt-4 flex flex-col items-center border-2 border-red-700! py-10 text-center">
            <span class="flex size-20 items-center justify-center rounded-3xl bg-red-700 text-white">
                <x-icono nombre="alerta" class="size-10" />
            </span>
            <h1 class="mt-4 text-3xl font-extrabold text-red-800">El evento ya finalizó</h1>
            <p class="mt-2 max-w-md text-lg font-bold">
                «{{ $evento->nombre }}» venció el {{ $evento->fecha_vencimiento->isoFormat('D [de] MMMM [de] YYYY, h:mm a') }}.
            </p>
            <p class="mt-1 max-w-md font-semibold text-stone-700">
                No se pueden consultar ni entregar tarjetas. Si es un error, el administrador puede ajustar el vencimiento en Eventos.
            </p>
        </section>
    @elseif (! $evento)
        <x-vacio icono="evento" titulo="No hay un evento activo">
            <p>Un administrador debe activar un evento para empezar a despachar.</p>
        </x-vacio>
    @elseif (! $puesto && ! $puedeElegir)
        <section class="panel mt-4 border-2 border-amber-500 bg-amber-100 text-lg font-bold text-amber-950">
            No tienes un puesto asignado en el evento activo. Avisa al administrador.
        </section>
    @elseif (! $puesto)
        @if ($puestos->isEmpty())
            <x-vacio icono="puesto" titulo="Este evento no tiene puestos activos">
                <p>Créalos o actívalos en el panel de administración.</p>
            </x-vacio>
        @else
            <h1 class="pt-2 text-2xl font-extrabold">¿Qué puesto vas a operar?</h1>
            <ul class="grid gap-3 pb-6 sm:grid-cols-2">
                @foreach ($puestos as $opcion)
                    <li class="flex">
                        <a href="{{ route('puesto.index', ['puesto' => $opcion->id]) }}" class="panel flex min-h-20 w-full items-center gap-4 transition hover:border-stone-400 active:scale-[.99]">
                            <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-acento text-acento-contraste">
                                <x-icono nombre="puesto" class="size-6" />
                            </span>
                            <span class="min-w-0">
                                <span class="block text-lg font-extrabold wrap-break-word">{{ $opcion->nombre }}</span>
                                @if ($opcion->ubicacion)
                                    <span class="block text-sm font-semibold text-stone-600">{{ $opcion->ubicacion }}</span>
                                @endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    @else
        <div data-puesto class="pb-8">
            <noscript>
                <p class="panel font-bold">El despacho necesita JavaScript para funcionar.</p>
            </noscript>

            <p role="alert" class="mb-3 rounded-2xl border-2 border-red-600 bg-red-50 p-4 text-lg font-extrabold text-red-900" data-error hidden></p>

            {{-- 1. Leer la tarjeta --}}
            <section class="panel mx-auto max-w-lg space-y-3" data-vista="escanear">
                <h2 class="text-center text-xl font-extrabold">Escanea la tarjeta del cliente</h2>
                <x-escaner boton="Ver pedido" />
            </section>

            <section class="panel py-12 text-center" data-vista="cargando" hidden>
                <div class="mx-auto size-14 animate-spin rounded-full border-6 border-stone-200 border-t-marca" aria-hidden="true"></div>
                <p role="status" class="mt-4 text-xl font-extrabold" data-cargando-texto>Buscando la tarjeta…</p>
            </section>

            {{-- 2. Pedido --}}
            <section class="mx-auto max-w-2xl space-y-3" data-vista="tarjeta" hidden>
                <div role="status" aria-live="assertive" class="rounded-2xl border-4 p-4 text-center shadow-lg data-completa:border-emerald-700 data-completa:bg-emerald-700 data-completa:text-white not-data-completa:border-amber-500 not-data-completa:bg-amber-200 not-data-completa:text-amber-950" data-resultado hidden>
                    <p class="text-2xl leading-snug font-extrabold" data-resultado-mensaje></p>
                    <p class="mt-2 font-bold" data-resultado-detalle></p>
                    <p class="mt-1 font-extrabold" data-resultado-pendiente hidden></p>
                    <button type="button" class="btn mt-3 min-h-16 w-full bg-stone-900 text-lg text-white" data-siguiente>Escanear siguiente tarjeta</button>
                </div>

                <div class="panel space-y-3 border-2 border-amber-500 text-center" data-sin-respuesta hidden>
                    <p class="text-lg font-extrabold">No pudimos confirmar la entrega.</p>
                    <p class="font-semibold">Pulsa «Reintentar» cuando haya señal. <strong>No se descontará dos veces.</strong></p>
                    <button type="button" class="btn btn-primario min-h-14 w-full" data-reintentar>Reintentar</button>
                    <button type="button" class="btn btn-secundario w-full" data-recargar>Volver a consultar la tarjeta</button>
                </div>

                <div class="text-center">
                    <p class="text-2xl leading-tight font-extrabold wrap-anywhere" data-cliente></p>
                    <p class="font-mono text-lg font-bold tracking-[0.2em] text-stone-600" data-codigo></p>
                </div>

                <div class="space-y-3" data-bloque-mios>
                    <h2 class="text-lg font-extrabold">Entregar aquí</h2>
                    <ul class="space-y-3" data-mios></ul>
                    <p class="panel text-center text-lg font-extrabold" data-nada hidden>No hay nada pendiente en este puesto.</p>
                </div>

                <div class="space-y-2" data-bloque-otros>
                    <h2 class="text-base font-extrabold text-stone-600">Solo para informar (no se entrega aquí)</h2>
                    <ul class="space-y-2" data-otros></ul>
                </div>

                <button type="button" class="btn btn-secundario min-h-16 w-full text-lg" data-siguiente>Escanear siguiente tarjeta</button>
            </section>

            <template data-plantilla-mio>
                <li class="space-y-3 rounded-2xl border-4 border-emerald-600 bg-white p-4 shadow-sm">
                    <div>
                        <p class="text-2xl leading-tight font-extrabold wrap-break-word" data-producto></p>
                        <p class="text-lg font-bold text-stone-700" data-pendiente></p>
                    </div>
                    <button type="button" class="btn min-h-16 w-full bg-emerald-700 text-xl text-white" data-todo></button>
                    <div class="flex items-center gap-2 border-t border-stone-200 pt-3" data-parcial>
                        <button type="button" class="btn btn-secundario size-14 shrink-0 px-0 text-3xl leading-none" data-menos>−</button>
                        <output class="min-w-10 text-center text-3xl font-extrabold" data-cantidad>1</output>
                        <button type="button" class="btn btn-secundario size-14 shrink-0 px-0 text-3xl leading-none" data-mas>+</button>
                        <button type="button" class="btn btn-secundario min-h-14 min-w-0 flex-1 border-emerald-700 px-2 leading-tight" data-entregar-parcial>Entregar parcial</button>
                    </div>
                </li>
            </template>

            <template data-plantilla-otro>
                <li class="flex items-start justify-between gap-3 rounded-2xl border border-stone-300 bg-stone-100 p-3 text-stone-600">
                    <div class="min-w-0">
                        <p class="font-extrabold wrap-break-word" data-producto></p>
                        <p class="text-sm font-semibold wrap-break-word" data-donde></p>
                    </div>
                    <span class="shrink-0 rounded-full bg-stone-200 px-3 py-1 text-sm font-extrabold" data-situacion></span>
                </li>
            </template>

            <script type="application/json" data-puesto-datos>{!! json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
        </div>

        @vite('resources/js/puesto.js')
    @endif
</x-layouts.pos>
