@php
    use App\Support\Dinero;

    if ($cierre) {
        $evento = $cierre->evento;
        $totales = $cierre->totales();
        $tarjetas = $cierre->tarjetas();
        $productos = $cierre->porProducto();
        $cajeros = $cierre->porCajero();
        $vendidos = $productos->sum('vendidos');
        $entregados = $productos->sum('entregados');
        $avance = $vendidos ? round($entregados * 100 / $vendidos) : 0;
    }
@endphp

<x-layouts.app titulo="Cierre">
    @if (! $empresa)
        <x-vacio icono="iglesia" titulo="Elige una iglesia">
            <p>Selecciona cuál vas a administrar para ver su cierre.</p>
            <a href="{{ route('admin.empresas.index') }}" class="btn btn-primario">Ver iglesias</a>
        </x-vacio>
    @elseif (! $cierre)
        <x-vacio icono="evento" titulo="No hay un evento activo">
            <p>El cierre se calcula sobre el evento activo.</p>
            <a href="{{ route('admin.eventos.index') }}" class="btn btn-primario">Ir a eventos</a>
        </x-vacio>
    @else
        <x-admin.encabezado titulo="Cierre del evento" :subtitulo="$evento->nombre.' · '.$evento->fecha_evento->format('d/m/Y')">
            <div class="grid grid-cols-1 gap-2 sm:flex">
                <a href="{{ route('admin.dashboard.exportar') }}" class="btn btn-primario min-h-14 sm:min-h-12" download>Exportar Cierre (CSV)</a>
                <a href="{{ route('admin.dashboard') }}" class="btn btn-secundario">Actualizar</a>
            </div>
        </x-admin.encabezado>

        @if ($evento->estaVencido())
            <p role="status" class="rounded-2xl border-2 border-red-700 bg-red-50 p-4 font-extrabold text-red-900">
                Evento vencido: caja y puestos están bloqueados. Estas son sus cifras de cierre.
            </p>
        @endif

        {{-- Cifra principal --}}
        <section class="rounded-2xl bg-marca p-5 text-center text-marca-contraste shadow-sm" aria-label="Total recaudado">
            <p class="text-base font-extrabold">Total recaudado</p>
            <p class="text-5xl leading-tight font-extrabold wrap-anywhere sm:text-6xl" data-kpi="recaudado">{{ Dinero::dolares($totales['recaudado']) }}</p>
            <p class="text-3xl font-extrabold wrap-anywhere" data-kpi="recaudado-bs">{{ Dinero::bolivares($cierre->enBolivares($totales['recaudado'])) }}</p>
            <p class="mt-1 text-sm font-bold">
                {{ $totales['pagos'] }} {{ $totales['pagos'] === 1 ? 'pago' : 'pagos' }} ·
                Bs. calculados con la tasa actual del evento: Bs. {{ number_format((float) $evento->tasa_cambio, 2, ',', '.') }} / $
            </p>
        </section>

        <section aria-labelledby="titulo-tarjetas" class="space-y-2">
            <h2 id="titulo-tarjetas" class="text-xl font-extrabold">Tarjetas</h2>
            <ul class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                @foreach ([
                    'virgen' => ['Nuevas sin uso', 'border-t-sky-500'],
                    'activa' => ['Activas', 'border-t-amber-500'],
                    'completada' => ['Completadas', 'border-t-emerald-600'],
                    'anulada' => ['Anuladas', 'border-t-stone-500'],
                ] as $estado => [$nombre, $borde])
                    <li class="rounded-2xl border border-t-4 border-stone-200 bg-white p-4 shadow-sm {{ $borde }}" data-kpi="tarjetas-{{ $estado }}">
                        <p class="text-4xl font-extrabold">{{ $tarjetas[$estado] }}</p>
                        <p class="font-extrabold">{{ $nombre }}</p>
                    </li>
                @endforeach
            </ul>
        </section>

        <section aria-labelledby="titulo-unidades" class="panel space-y-3">
            <h2 id="titulo-unidades" class="text-xl font-extrabold">Unidades</h2>
            <dl class="grid grid-cols-3 gap-2 text-center">
                @foreach (['vendidas' => ['Vendidas', $vendidos], 'entregadas' => ['Entregadas', $entregados], 'pendientes' => ['Por entregar', $vendidos - $entregados]] as $clave => [$nombre, $valor])
                    <div class="flex min-w-0 flex-col-reverse" data-kpi="unidades-{{ $clave }}">
                        <dt class="text-sm font-bold text-stone-600">{{ $nombre }}</dt>
                        <dd class="text-3xl font-extrabold">{{ $valor }}</dd>
                    </div>
                @endforeach
            </dl>
            <div>
                <div class="h-4 overflow-hidden rounded-full bg-emerald-100" role="progressbar" aria-label="Unidades entregadas"
                     aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $avance }}">
                    <div class="h-full rounded-full bg-emerald-600" style="width: {{ $avance }}%"></div>
                </div>
                <p class="mt-1 text-center text-sm font-bold text-stone-600">{{ $avance }} % entregado</p>
            </div>
        </section>

        <section aria-labelledby="titulo-metodos" class="space-y-2">
            <h2 id="titulo-metodos" class="text-xl font-extrabold">Recaudación por método de pago</h2>
            <table class="tabla" data-tabla="metodos">
                <thead>
                    <tr><th>Método</th><th>Pagos</th><th>Total</th></tr>
                </thead>
                <tbody>
                    @foreach ($cierre->porMetodo() as $metodo)
                        <tr data-metodo="{{ $metodo['metodo'] }}">
                            <td class="tabla-titulo">{{ $metodo['nombre'] }}</td>
                            <td data-label="Pagos"><span class="tabular-nums">{{ $metodo['pagos'] }}</span></td>
                            <td data-label="Total"><x-importe :centavos="$metodo['total']" :cierre="$cierre" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section aria-labelledby="titulo-cajeros" class="space-y-2">
            <h2 id="titulo-cajeros" class="text-xl font-extrabold">Cuadre por cajero</h2>
            @if ($cajeros->isEmpty())
                <p class="panel font-semibold text-stone-600">Todavía no se han registrado pagos.</p>
            @else
                <table class="tabla" data-tabla="cajeros">
                    <thead>
                        <tr><th>Cajero</th><th>Pagos registrados</th><th>Total cobrado</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($cajeros as $cajero)
                            <tr>
                                <td class="tabla-titulo">{{ $cajero['nombre'] }}</td>
                                <td data-label="Pagos registrados"><span class="tabular-nums">{{ $cajero['pagos'] }}</span></td>
                                <td data-label="Total cobrado"><x-importe :centavos="$cajero['total']" :cierre="$cierre" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section aria-labelledby="titulo-inventario" class="space-y-2">
            <h2 id="titulo-inventario" class="text-xl font-extrabold">Inventario por puesto y producto</h2>
            @if ($productos->isEmpty())
                <p class="panel font-semibold text-stone-600">Este evento no tiene productos.</p>
            @else
                <table class="tabla" data-tabla="inventario">
                    <thead>
                        <tr><th>Producto</th><th>Puesto</th><th>Vendidos</th><th>Entregados</th><th>Pendientes</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($productos as $producto)
                            <tr>
                                <td class="tabla-titulo">{{ $producto['producto'] }}</td>
                                <td data-label="Puesto"><span>{{ $producto['puesto'] }}</span></td>
                                <td data-label="Vendidos"><span class="tabular-nums">{{ $producto['vendidos'] }}</span></td>
                                <td data-label="Entregados"><span class="tabular-nums">{{ $producto['entregados'] }}</span></td>
                                <td data-label="Pendientes">
                                    <span @class(['inline-block min-w-8 rounded-full px-2 text-center font-extrabold tabular-nums', 'bg-amber-200 text-amber-950' => $producto['pendientes'] > 0])>{{ $producto['pendientes'] }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @endif
</x-layouts.app>
