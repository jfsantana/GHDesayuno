@props(['titulo'])

@php
    use App\Support\Menu;

    $usuario = auth()->user();
    $grupos = Menu::grupos($usuario);
    $items = Menu::items($usuario);
    $avisos = Menu::avisos($usuario);
    $lateral = Menu::lateral($usuario);

    // Destino y grupo donde está la persona (para marcarlo y mostrar "Grupo › Destino").
    $actual = collect($items)->first(fn ($i) => request()->routeIs($i['activo']));
    $grupoActual = collect($grupos)->first(fn ($g) => collect($g['items'])->contains($actual));

    // Barra inferior del celular: con menú lateral, solo los marcados `barra` y "Más".
    $enBarra = $lateral ? collect($items)->filter(fn ($i) => $i['barra'] ?? false)->all() : $items;
    $enMas = $lateral ? collect($items)->reject(fn ($i) => $i['barra'] ?? false)->all() : [];
    $avisosMas = collect($enMas)->sum(fn ($i) => $avisos[$i['aviso'] ?? ''] ?? 0);
    $contador = fn (int $n) => $n > 99 ? '99+' : $n;

    // Preferencias de la persona (cookies simples que escribe el navegador): menú oculto y grupos que abrió.
    // Por defecto los grupos arrancan contraídos.
    $oculto = $lateral && request()->cookie('menu-lateral') === 'oculto';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-lateral="{{ $oculto ? 'oculto' : 'visible' }}">
<x-layouts.head :marca="$marca" :titulo="$titulo" />
<body class="min-h-dvh bg-amber-50/40 font-sans text-stone-900 antialiased">
    <header class="sticky top-0 z-30 border-b border-stone-200 bg-white shadow-sm shadow-stone-900/5">
        <div class="h-1.5 bg-linear-to-r from-marca to-acento"></div>

        <div @class(['flex items-center gap-3 px-4 py-2.5', 'mx-auto max-w-5xl' => ! $lateral])>
            @if ($lateral)
                <button type="button" data-lateral-alternar aria-controls="menu-lateral" aria-expanded="{{ $oculto ? 'false' : 'true' }}"
                        class="btn btn-secundario hidden min-w-12 px-3 md:inline-flex" title="Mostrar u ocultar el menú">
                    <x-icono nombre="menu" class="size-5" />
                    <span class="sr-only">Mostrar u ocultar el menú</span>
                </button>
            @endif

            <a href="{{ route($usuario->rutaInicio()) }}" class="flex min-h-12 min-w-0 flex-1 items-center gap-3">
                <x-logo-empresa :marca="$marca" class="size-12 text-lg" />

                <span class="min-w-0">
                    <span class="block truncate text-base leading-tight font-extrabold sm:text-lg">{{ $marca->nombre }}</span>
                    <span class="block truncate text-sm font-semibold text-stone-600">
                        {{ $marca->periodo }}
                    </span>
                </span>
            </a>

            {{-- Barra simple en tablet y escritorio (hasta 4 destinos) --}}
            @unless ($lateral)
                <nav aria-label="Principal" class="hidden items-center gap-2 md:flex">
                    @foreach ($items as $opcion)
                        <a href="{{ route($opcion['ruta']) }}"
                           @class(['btn px-4', 'btn-primario' => request()->routeIs($opcion['activo']), 'btn-secundario' => ! request()->routeIs($opcion['activo'])])
                           @if (request()->routeIs($opcion['activo'])) aria-current="page" @endif>
                            <x-icono :nombre="$opcion['icono']" class="size-5" />
                            {{ $opcion['texto'] }}
                        </a>
                    @endforeach
                </nav>
            @endunless

            {{-- Menú de la persona: nombre, rol y salir --}}
            <div class="relative" data-menu>
                <button type="button" data-menu-boton aria-expanded="false" aria-controls="menu-usuario" aria-haspopup="true"
                        class="btn btn-secundario gap-2 px-3">
                    <span class="flex size-8 items-center justify-center rounded-full bg-marca text-sm font-extrabold text-marca-contraste" aria-hidden="true">{{ \Illuminate\Support\Str::of($usuario->name)->substr(0, 1)->upper() }}</span>
                    <span class="hidden max-w-40 truncate text-sm sm:inline">{{ $usuario->name }}</span>
                    <x-icono nombre="abajo" class="size-4" />
                    <span class="sr-only">Menú de {{ $usuario->name }}</span>
                </button>

                <div id="menu-usuario" hidden class="absolute top-full right-0 z-40 mt-2 w-72 rounded-2xl border border-stone-200 bg-white p-2 shadow-lg shadow-stone-900/10">
                    <div class="px-3 py-2">
                        <p class="truncate text-base font-extrabold">{{ $usuario->name }}</p>
                        <p class="text-sm font-semibold text-stone-600">{{ $usuario->etiquetaRol() }}</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}" data-confirmar="¿Quieres cerrar tu sesión?" class="border-t border-stone-200 pt-2">
                        @csrf
                        <button type="submit" class="btn btn-peligro w-full justify-start gap-3 px-3">
                            <x-icono nombre="salir" class="size-5" />
                            Salir
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </header>

    {{-- Estructura: con menú lateral, columna tenue a la izquierda y el contenido a su lado; si no, una sola columna. --}}
    <div @class(['flex min-h-[calc(100dvh-4.75rem)] w-full', 'mx-auto max-w-5xl px-4' => ! $lateral])>
        {{-- Menú lateral con grupos que se contraen (tablet y escritorio). Se puede ocultar del todo. --}}
        @if ($lateral)
            <aside id="menu-lateral" class="lateral-menu hidden w-64 shrink-0 border-r border-marca/15 bg-marca/10 md:block">
                <div class="sticky top-[4.75rem] flex h-[calc(100dvh-4.75rem)] flex-col">
                <nav aria-label="Principal" class="min-h-0 flex-1 space-y-1 overflow-y-auto p-3">
                    @foreach ($grupos as $grupo)
                        @php($slug = \Illuminate\Support\Str::slug($grupo['titulo'] ?? 'menu'))
                        @php($contieneActual = collect($grupo['items'])->contains($actual))
                        @php($pendientes = collect($grupo['items'])->sum(fn ($i) => $avisos[$i['aviso'] ?? ''] ?? 0))

                        {{-- Nativo: se abre y cierra con teclado o toque. Arranca contraído; el grupo donde estás se ve abierto. --}}
                        <details data-grupo="{{ $slug }}" class="group"{{ $contieneActual ? ' open' : '' }}>
                            <summary class="flex min-h-10 cursor-pointer list-none items-center gap-2 rounded-lg px-3 text-xs font-extrabold tracking-wider text-stone-600 uppercase select-none hover:bg-white/60 [&::-webkit-details-marker]:hidden">
                                <span class="min-w-0 flex-1 truncate">{{ $grupo['titulo'] }}</span>
                                @if ($pendientes > 0)
                                    <span class="min-w-5 rounded-full bg-red-600 px-1.5 text-center text-xs font-extrabold text-white group-open:hidden">{{ $contador($pendientes) }}<span class="sr-only"> pendientes</span></span>
                                @endif
                                <x-icono nombre="abajo" class="size-4 transition group-open:rotate-180" />
                            </summary>

                            <div class="space-y-1 pt-1 pb-2">
                                @foreach ($grupo['items'] as $opcion)
                                    @php($esActual = request()->routeIs($opcion['activo']))
                                    @php($n = $avisos[$opcion['aviso'] ?? ''] ?? 0)
                                    <a href="{{ route($opcion['ruta']) }}"
                                       @class([
                                           'flex min-h-12 items-center gap-3 rounded-xl px-3 text-base font-bold',
                                           'bg-marca text-marca-contraste shadow-sm' => $esActual,
                                           'text-stone-800 hover:bg-white/70 active:bg-white' => ! $esActual,
                                       ])
                                       @if ($esActual) aria-current="page" @endif>
                                        <x-icono :nombre="$opcion['icono']" class="size-5" />
                                        <span class="min-w-0 flex-1 truncate">{{ $opcion['texto'] }}</span>
                                        @if ($n > 0)
                                            <span class="min-w-6 rounded-full bg-red-600 px-2 text-center text-xs font-extrabold text-white">{{ $contador($n) }}<span class="sr-only"> pendientes</span></span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                </nav>

                {{-- Pie al fondo del menú: no estorba en la pantalla principal. --}}
                <x-venecode.pie :compacto="true" class="border-t border-marca/15 px-3 py-2" />
                </div>
            </aside>
        @endif

        <div class="min-w-0 flex-1">
            <main @class(['w-full space-y-4 pt-4 pb-32 md:pt-6 md:pb-12', 'lateral-ancho mx-auto max-w-6xl px-4 md:px-6' => $lateral])>
                @if ($lateral && $actual && $grupoActual['titulo'])
                    <p class="text-sm font-bold text-stone-600">{{ $grupoActual['titulo'] }} <span aria-hidden="true">›</span> {{ $actual['texto'] }}</p>
                @endif

                <x-alertas />

                {{ $slot }}

                {{-- Con menú lateral el pie va en el menú; aquí solo en celular o con el menú oculto. --}}
                <x-venecode.pie @class(['pie-principal', 'md:hidden' => $lateral]) />
            </main>
        </div>
    </div>

    {{-- Barra inferior en celulares, al alcance del pulgar --}}
    <nav aria-label="Principal" class="fixed inset-x-0 bottom-0 z-30 border-t border-stone-300 bg-white pb-[env(safe-area-inset-bottom)] shadow-[0_-4px_12px_rgb(28_25_23/0.08)] md:hidden">
        <div class="mx-auto flex max-w-md gap-2 p-2">
            @foreach ($enBarra as $opcion)
                @php($esActual = request()->routeIs($opcion['activo']))
                @php($n = $avisos[$opcion['aviso'] ?? ''] ?? 0)
                <a href="{{ route($opcion['ruta']) }}"
                   @class([
                       'relative flex min-h-14 min-w-0 flex-1 flex-col items-center justify-center gap-0.5 rounded-xl text-sm font-extrabold',
                       'bg-marca text-marca-contraste' => $esActual,
                       'text-stone-700 active:bg-stone-100' => ! $esActual,
                   ])
                   @if ($esActual) aria-current="page" @endif>
                    <x-icono :nombre="$opcion['icono']" class="size-6" />
                    <span class="max-w-full truncate">{{ $opcion['texto'] }}</span>
                    @if ($n > 0)
                        <span class="absolute top-1 right-2 min-w-5 rounded-full bg-red-600 px-1.5 text-center text-xs font-extrabold text-white">{{ $contador($n) }}<span class="sr-only"> pendientes</span></span>
                    @endif
                </a>
            @endforeach

            @if ($enMas)
                <div class="flex flex-1" data-menu>
                    <button type="button" data-menu-boton aria-expanded="false" aria-controls="hoja-mas" aria-haspopup="true"
                            class="relative flex min-h-14 w-full cursor-pointer flex-col items-center justify-center gap-0.5 rounded-xl text-sm font-extrabold text-stone-700 active:bg-stone-100">
                        <x-icono nombre="menu" class="size-6" />
                        Más
                        @if ($avisosMas > 0)
                            <span class="absolute top-1 right-3 size-3 rounded-full bg-red-600" aria-hidden="true"></span>
                            <span class="sr-only">{{ $avisosMas }} pendientes</span>
                        @endif
                    </button>
                </div>
            @endif
        </div>
    </nav>

    {{-- "Más": el resto de las opciones, agrupadas --}}
    @if ($enMas)
        <div id="hoja-mas" hidden class="fixed inset-0 z-40 md:hidden" data-menu role="dialog" aria-modal="true" aria-label="Más opciones">
            <div class="absolute inset-0 bg-stone-900/50" data-menu-cerrar></div>
            <div class="absolute inset-x-0 bottom-0 max-h-[80dvh] overflow-y-auto rounded-t-3xl bg-white p-4 pb-[calc(1rem+env(safe-area-inset-bottom))] shadow-2xl">
                <div class="mb-2 flex items-center justify-between">
                    <p class="text-lg font-extrabold">Más opciones</p>
                    <button type="button" data-menu-cerrar class="btn btn-secundario min-w-12 px-3">
                        <x-icono nombre="cerrar" class="size-5" />
                        <span class="sr-only">Cerrar</span>
                    </button>
                </div>

                @foreach ($grupos as $grupo)
                    @php($delGrupo = collect($grupo['items'])->reject(fn ($i) => $i['barra'] ?? false))
                    @continue($delGrupo->isEmpty())

                    @php($avisosGrupo = $delGrupo->sum(fn ($i) => $avisos[$i['aviso'] ?? ''] ?? 0))
                    @php($tieneActual = $delGrupo->contains(fn ($i) => request()->routeIs($i['activo'])))

                    {{-- Los grupos con título se contraen (cerrados salvo el de la página actual) para que la hoja no sea larga. --}}
                    <details class="group border-b border-stone-200 last:border-0"{{ $tieneActual || ! $grupo['titulo'] ? ' open' : '' }}>
                        @if ($grupo['titulo'])
                            <summary class="flex min-h-12 cursor-pointer list-none items-center gap-2 px-1 text-sm font-extrabold tracking-wider text-stone-600 uppercase [&::-webkit-details-marker]:hidden">
                                <span class="flex-1">{{ $grupo['titulo'] }}</span>
                                @if ($avisosGrupo > 0)
                                    <span class="min-w-6 rounded-full bg-red-600 px-2 text-center text-xs font-extrabold text-white group-open:hidden">{{ $contador($avisosGrupo) }}<span class="sr-only"> pendientes</span></span>
                                @endif
                                <x-icono nombre="abajo" class="size-5 transition-transform group-open:rotate-180" />
                            </summary>
                        @endif

                    <div class="grid grid-cols-1 gap-1 pb-2">
                        @foreach ($delGrupo as $opcion)
                            @php($esActual = request()->routeIs($opcion['activo']))
                            @php($n = $avisos[$opcion['aviso'] ?? ''] ?? 0)
                            <a href="{{ route($opcion['ruta']) }}"
                               @class([
                                   'flex min-h-12 items-center gap-3 rounded-xl px-3 text-base font-bold',
                                   'bg-marca text-marca-contraste' => $esActual,
                                   'text-stone-800 active:bg-stone-100' => ! $esActual,
                               ])
                               @if ($esActual) aria-current="page" @endif>
                                <x-icono :nombre="$opcion['icono']" class="size-5" />
                                <span class="min-w-0 flex-1 truncate">{{ $opcion['texto'] }}</span>
                                @if ($n > 0)
                                    <span class="min-w-6 rounded-full bg-red-600 px-2 text-center text-xs font-extrabold text-white">{{ $contador($n) }}<span class="sr-only"> pendientes</span></span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                    </details>
                @endforeach
            </div>
        </div>
    @endif

    @stack('scripts')
</body>
</html>
