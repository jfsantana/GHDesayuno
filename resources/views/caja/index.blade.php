@php
    $bloqueo = $catalogo['bloqueo'];
    $tasa = $evento ? number_format((float) $evento->tasa_cambio, 2, ',', '.') : null;
    $datos = [
        'urls' => [
            'catalogo' => route('caja.catalogo'),
            'buscar' => route('caja.buscar'),
            'procesar' => route('caja.procesar'),
            'acceso' => route('login'),
        ],
        'catalogo' => $catalogo,
        'alfabeto' => \App\Models\Tarjeta::ALFABETO,
        'librerias' => config('librerias'),
    ];
@endphp

<x-layouts.pos titulo="Caja" :espacio-inferior="! $bloqueo">
    @unless ($bloqueo)
        <x-slot:barra>
            <div class="mx-auto max-w-5xl space-y-2 px-3 pb-2">
                <p class="rounded-xl bg-acento px-3 py-1.5 text-center text-base font-extrabold text-acento-contraste">
                    Tasa: <span data-tasa>Bs. {{ $tasa }}</span> / $
                </p>

                <div role="tablist" aria-label="Secciones de caja" class="grid grid-cols-2 gap-1 rounded-2xl bg-stone-100 p-1">
                    <button type="button" role="tab" id="tab-vender" aria-controls="panel-vender" aria-selected="true" data-pestana="vender"
                            class="btn text-stone-700 aria-selected:bg-marca aria-selected:text-marca-contraste">
                        <x-icono nombre="caja" class="hidden size-5 sm:block" /> Vender
                    </button>
                    <button type="button" role="tab" id="tab-buscar" aria-controls="panel-buscar" aria-selected="false" data-pestana="buscar"
                            class="btn text-stone-700 aria-selected:bg-marca aria-selected:text-marca-contraste">
                        <x-icono nombre="equipo" class="hidden size-5 sm:block" /> Buscar tarjeta
                    </button>
                </div>
            </div>
        </x-slot:barra>
    @endunless

    @if ($bloqueo === 'vencido')
        <section role="alert" class="panel mt-4 flex flex-col items-center border-2 border-red-700! py-10 text-center">
            <span class="flex size-20 items-center justify-center rounded-3xl bg-red-700 text-white">
                <x-icono nombre="alerta" class="size-10" />
            </span>
            <h1 class="mt-4 text-3xl font-extrabold text-red-800">El evento ya finalizó</h1>
            <p class="mt-2 max-w-md text-lg font-bold">
                «{{ $evento->nombre }}» venció el {{ $evento->fecha_vencimiento->isoFormat('D [de] MMMM [de] YYYY, h:mm a') }}.
            </p>
            <p class="mt-1 max-w-md font-semibold text-stone-700">
                No se pueden vender, activar ni recargar tarjetas. Si es un error, el administrador puede ajustar el vencimiento en Eventos.
            </p>
        </section>
    @elseif ($bloqueo === 'sin_evento')
        <x-vacio icono="evento" titulo="No hay un evento activo">
            <p>Un administrador debe activar un evento para empezar a vender.</p>
        </x-vacio>
    @else
        <div data-caja>
            {{-- Resultado del último cobro --}}
            <div role="status" aria-live="assertive" class="mb-3 rounded-2xl bg-emerald-700 p-4 text-white shadow-lg" data-exito hidden>
                <p class="text-lg leading-snug font-extrabold" data-exito-mensaje></p>
                <p class="mt-1 text-center font-mono text-4xl font-extrabold tracking-[0.2em]" data-exito-codigo></p>
                <p class="mt-1 text-center font-bold" data-exito-detalle></p>
                <button type="button" class="btn mt-3 w-full bg-white text-emerald-900" data-exito-cerrar>Siguiente cliente</button>
            </div>

            <p role="alert" class="mb-3 rounded-2xl border-2 border-amber-500 bg-amber-100 p-4 font-bold text-amber-950" data-aviso hidden></p>

            <noscript>
                <p class="panel font-bold">La caja necesita JavaScript para funcionar.</p>
            </noscript>

            <section id="panel-vender" role="tabpanel" aria-labelledby="tab-vender" data-panel="vender">
                <h1 class="sr-only">Armar el pedido</h1>

                {{-- Primero el tipo de producto, después el nombre. --}}
                <div class="mb-3 space-y-2" data-filtros>
                    <div role="group" aria-label="Categorías" class="flex flex-wrap gap-1.5 sm:gap-2" data-categorias hidden></div>
                    <label for="buscar-producto" class="sr-only">Buscar producto por nombre</label>
                    <input id="buscar-producto" type="search" class="campo min-h-12 text-base" placeholder="Buscar producto…" autocomplete="off" enterkeyhint="search">
                </div>

                <template data-plantilla-categoria>
                    <button type="button" class="btn btn-secundario max-w-full grow gap-1 px-2 text-xs leading-tight sm:gap-2 sm:px-3 sm:text-sm aria-pressed:border-stone-900 aria-pressed:bg-acento aria-pressed:text-acento-contraste">
                        <span class="min-w-0 wrap-break-word" data-nombre></span>
                        <span class="rounded-full bg-stone-900 px-2 py-0.5 text-xs text-white" data-marcados hidden></span>
                    </button>
                </template>

                <div class="panel mb-3 space-y-3 text-center" data-sin-coincidencias hidden>
                    <p class="font-bold">No hay productos con ese nombre en esta categoría.</p>
                    <button type="button" class="btn btn-secundario w-full" data-ver-todos>Ver todos los productos</button>
                </div>

                <ul class="grid grid-cols-1 gap-2 min-[360px]:grid-cols-2 md:grid-cols-3 lg:grid-cols-4" data-productos></ul>
                <p class="panel text-center font-bold" data-sin-productos hidden>
                    Este evento no tiene productos disponibles. Pide al administrador que los active.
                </p>

                {{-- Total siempre a la vista --}}
                <div class="fixed inset-x-0 bottom-0 z-20 border-t-2 border-stone-300 bg-white pb-[env(safe-area-inset-bottom)] shadow-[0_-6px_16px_rgb(28_25_23/0.12)]">
                    <div class="mx-auto max-w-5xl px-3 pt-2 pb-3">
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-xs font-extrabold tracking-wide text-stone-600">TOTAL A PAGAR · <span data-unidades>0 productos</span></p>
                                <p class="text-4xl leading-none font-extrabold" data-total>$ 0,00</p>
                                <p class="text-2xl leading-tight font-extrabold text-emerald-800" data-total-bs>Bs. 0,00</p>
                            </div>
                            <button type="button" class="btn btn-secundario shrink-0 px-3" data-vaciar disabled>Vaciar</button>
                        </div>
                        <button type="button" class="btn btn-primario mt-2 min-h-14 w-full px-2 text-lg" data-cobrar disabled>
                            Cobrar y Asignar Tarjeta
                        </button>
                    </div>
                </div>
            </section>

            <section id="panel-buscar" role="tabpanel" aria-labelledby="tab-buscar" class="space-y-3" data-panel="buscar" hidden>
                <form class="panel space-y-3" data-buscar>
                    <div>
                        <h2 class="text-xl font-extrabold">¿Tarjeta perdida?</h2>
                        <p class="font-semibold text-stone-600">Busca por el nombre del comprador en este evento.</p>
                    </div>
                    <label for="buscar-nombre" class="sr-only">Nombre del cliente</label>
                    <input id="buscar-nombre" type="search" class="campo" placeholder="Ej. María" maxlength="100" autocomplete="off" enterkeyhint="search">
                    <button type="submit" class="btn btn-primario min-h-14 w-full">Buscar</button>
                </form>

                <p role="status" class="text-center font-bold text-stone-700" data-buscar-estado hidden></p>
                <ul class="grid gap-3 pb-6 md:grid-cols-2" data-resultados></ul>
            </section>

            <template data-plantilla-producto>
                <li class="flex flex-col rounded-2xl border-2 border-stone-200 bg-white p-2 shadow-sm data-elegido:border-marca data-elegido:ring-2 data-elegido:ring-marca">
                    <p class="line-clamp-2 min-h-10 text-base leading-tight font-extrabold wrap-break-word" data-nombre></p>
                    <p class="truncate text-xs font-bold text-stone-600" data-puesto></p>
                    <p class="mt-1 text-2xl leading-none font-extrabold" data-precio></p>
                    <p class="text-sm font-extrabold text-emerald-800" data-precio-bs></p>
                    <div class="mt-auto flex items-center justify-between gap-1 pt-2">
                        <button type="button" class="btn btn-secundario size-12 shrink-0 px-0 text-3xl leading-none" data-menos>−</button>
                        <output class="min-w-8 text-center text-2xl font-extrabold" data-cantidad>0</output>
                        <button type="button" class="btn btn-primario size-12 shrink-0 px-0 text-3xl leading-none" data-mas>+</button>
                    </div>
                </li>
            </template>

            <template data-plantilla-resultado>
                <li class="panel space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <p class="min-w-0 text-lg leading-tight font-extrabold wrap-break-word" data-nombre></p>
                        <span class="shrink-0 rounded-full bg-stone-200 px-3 py-1 text-sm font-extrabold" data-estado></span>
                    </div>
                    <p class="text-center font-mono text-3xl font-extrabold tracking-[0.2em]" data-codigo></p>
                    <ul class="space-y-1 font-semibold" data-pendientes></ul>
                    <button type="button" class="btn btn-primario w-full" data-ver-qr><x-icono nombre="qr" class="size-5" /> Mostrar QR</button>
                </li>
            </template>

            {{-- Cobro y asignación de tarjeta --}}
            <dialog class="m-0 h-dvh max-h-dvh w-full max-w-none overflow-y-auto bg-white p-0 text-stone-900 backdrop:bg-stone-900/60 sm:m-auto sm:h-fit sm:max-h-[92dvh] sm:max-w-lg sm:rounded-3xl"
                    aria-labelledby="titulo-cobro" data-modal-cobro>
                <div class="space-y-4 p-4 pb-8">
                    <div class="flex items-center justify-between gap-2">
                        <h2 id="titulo-cobro" class="text-xl font-extrabold">Cobrar el pedido</h2>
                        <button type="button" class="btn btn-secundario px-4" data-cerrar>Cerrar</button>
                    </div>

                    <div class="rounded-2xl bg-marca p-4 text-center text-marca-contraste">
                        <p class="text-sm font-extrabold">TOTAL A COBRAR</p>
                        <p class="text-5xl leading-tight font-extrabold" data-modal-total></p>
                        <p class="text-3xl font-extrabold" data-modal-total-bs></p>
                        <p class="text-sm font-bold">Tasa: <span data-modal-tasa></span> / $</p>
                    </div>

                    <p role="alert" class="rounded-2xl border-2 border-red-600 bg-red-50 p-3 font-extrabold text-red-900" data-error hidden></p>

                    {{-- Paso 1: datos del pago --}}
                    <form class="space-y-4" data-paso="pago" novalidate>
                        <ul class="divide-y divide-stone-200 rounded-2xl border border-stone-200 px-3" data-resumen></ul>

                        <div>
                            <label for="nombre-cliente" class="etiqueta">Nombre del cliente</label>
                            <input id="nombre-cliente" type="text" class="campo" maxlength="255" autocomplete="off" autocapitalize="words" enterkeyhint="done">
                            <p class="mt-1 text-sm font-semibold text-stone-600">Obligatorio si la tarjeta es nueva sin uso. En una recarga puede quedar vacío.</p>
                        </div>

                        <fieldset>
                            <legend class="etiqueta">¿Cómo pagó?</legend>
                            <div class="grid grid-cols-2 gap-2">
                                @foreach ($metodos as $valor => $texto)
                                    <label class="flex min-h-14 cursor-pointer items-center justify-center rounded-xl border-2 border-stone-300 px-2 text-center font-extrabold has-checked:border-stone-900 has-checked:bg-acento has-checked:text-acento-contraste has-focus-visible:outline-3 has-focus-visible:outline-stone-900">
                                        <input type="radio" name="metodo_pago" value="{{ $valor }}" class="sr-only">
                                        {{ $texto }}
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>

                        <div>
                            <label for="referencia" class="etiqueta">Referencia (opcional)</label>
                            <input id="referencia" type="text" class="campo" maxlength="100" autocomplete="off" placeholder="Ej. últimos 4 dígitos">
                        </div>

                        <p class="rounded-xl bg-amber-100 p-3 text-center font-extrabold text-amber-950">Cobra y verifica el dinero antes de confirmar.</p>

                        <button type="submit" class="btn btn-primario min-h-16 w-full px-2 text-lg leading-tight" data-confirmar-pago>Confirmar Pago y Escanear QR</button>
                    </form>

                    {{-- Paso 2: leer la tarjeta --}}
                    <div class="space-y-3" data-paso="escaneo" hidden>
                        <p class="text-center text-lg font-extrabold">Escanea la tarjeta que le entregarás al cliente</p>

                        <x-escaner boton="Cargar en esta tarjeta" />

                        <button type="button" class="btn btn-secundario w-full" data-volver>Volver a los datos del pago</button>
                    </div>

                    {{-- La tarjeta ya pertenece a otra persona --}}
                    <div class="space-y-3 text-center" data-paso="recarga" hidden>
                        <p class="text-lg font-extrabold" data-recarga-texto></p>
                        <p class="font-semibold">Escribiste otro nombre. Confirma solo si es la tarjeta de este cliente.</p>
                        <button type="button" class="btn btn-primario min-h-14 w-full" data-confirmar-recarga>Sí, recargar esta tarjeta</button>
                        <button type="button" class="btn btn-secundario w-full" data-otra-tarjeta>No, usar otra tarjeta</button>
                    </div>

                    {{-- Registrando --}}
                    <div class="py-8 text-center" data-paso="enviando" hidden>
                        <div class="mx-auto size-14 animate-spin rounded-full border-6 border-stone-200 border-t-marca" aria-hidden="true"></div>
                        <p role="status" class="mt-4 text-xl font-extrabold">Registrando el pago…</p>
                    </div>

                    {{-- Sin respuesta del servidor --}}
                    <div class="space-y-3 text-center" data-paso="sin-respuesta" hidden>
                        <p class="text-lg font-extrabold">No pudimos confirmar si quedó registrado.</p>
                        <p class="font-semibold">Revisa la conexión y pulsa «Reintentar». <strong>No se cobrará dos veces.</strong></p>
                        <button type="button" class="btn btn-primario min-h-16 w-full" data-reintentar>Reintentar</button>
                    </div>
                </div>
            </dialog>

            {{-- QR de una tarjeta encontrada --}}
            <dialog class="m-auto w-[min(22rem,calc(100%-1.5rem))] rounded-3xl bg-white p-4 text-center text-stone-900 backdrop:bg-stone-900/70" aria-labelledby="titulo-qr" data-modal-qr>
                <h2 id="titulo-qr" class="text-lg font-extrabold wrap-break-word" data-qr-nombre></h2>
                <div class="mx-auto mt-3 flex aspect-square w-full max-w-64 items-center justify-center bg-white p-3 [&_img]:size-full" data-qr-caja></div>
                <p class="mt-2 font-mono text-3xl font-extrabold tracking-[0.2em]" data-qr-codigo></p>
                <p class="text-sm font-semibold text-stone-600">El cliente puede escanearlo o fotografiarlo.</p>
                <button type="button" class="btn btn-secundario mt-3 w-full" data-qr-cerrar>Cerrar</button>
            </dialog>

            <script type="application/json" data-caja-datos>{!! json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
        </div>

        @vite('resources/js/caja.js')
    @endif
</x-layouts.pos>
