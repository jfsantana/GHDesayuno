{{-- Tablero del hotel (Indicadores): por semana y solo en USD (V0.1 R30, R32). Solo consulta. --}}
@php $d = fn ($v) => \App\Support\Dinero::formato($v); @endphp
<x-layouts.app titulo="Indicadores">
    <x-encabezado titulo="Indicadores" :subtitulo="'Semana '.$periodo->codigo.' · '.$periodo->descripcion().' · cifras en vivo, en USD'">
        <a href="{{ route($prefijo.'.indicadores.pdf', ['periodo' => $periodo->codigo]) }}" class="btn btn-primario px-4">Imprimir (PDF)</a>
    </x-encabezado>

    @include('tableros.selector')

    <section aria-label="Resumen de la semana" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @include('tableros.cifra', ['titulo' => 'Desayunos entregados', 'valor' => $resumen->desayunos])
        @include('tableros.cifra', ['titulo' => 'Costo', 'valor' => 'USD '.$d($resumen->costo_usd)])
        @include('tableros.cifra', ['titulo' => 'Precio de referencia', 'valor' => 'USD '.$d($resumen->precio_usd)])
        @include('tableros.cifra', ['titulo' => 'Diferencia (precio - costo)', 'valor' => 'USD '.$d($resumen->dif_usd)])
    </section>

    @if ($alertas['anuladas']->isNotEmpty() || $alertas['sinDerecho']->isNotEmpty() || $alertas['porConciliar']->isNotEmpty() || $alertas['sinComida']->isNotEmpty())
        <section class="space-y-2 rounded-2xl border-2 border-amber-500 bg-amber-50 p-4" aria-labelledby="alertas">
            <h2 id="alertas" class="text-lg font-extrabold text-amber-950">Alertas</h2>
            @if ($alertas['anuladas']->isNotEmpty())
                <p class="font-bold text-amber-950">Anuladas esta semana porque la reserva se canceló en el ICG: {{ $alertas['anuladas']->count() }}</p>
                <ul class="list-disc pl-6 text-sm font-semibold">
                    @foreach ($alertas['anuladas'] as $t)
                        <li>Reserva {{ $t->reserva->num_reserva }} · tarjeta <span class="font-mono">{{ $t->codigo }}</span> · {{ $t->anulada_en->format('d/m/Y H:i') }}</li>
                    @endforeach
                </ul>
            @endif
            @if ($alertas['sinDerecho']->isNotEmpty())
                <p class="font-bold text-amber-950">Tarjetas activas con la reserva en un estado que no da desayuno: {{ $alertas['sinDerecho']->count() }}</p>
                <ul class="list-disc pl-6 text-sm font-semibold">
                    @foreach ($alertas['sinDerecho'] as $t)
                        <li>Reserva {{ $t->reserva->num_reserva }} · tarjeta <span class="font-mono">{{ $t->codigo }}</span> · avisado el {{ $t->reserva->alerta_cancelacion_en?->format('d/m/Y H:i') }}</li>
                    @endforeach
                </ul>
            @endif
            @if ($alertas['sinComida']->isNotEmpty())
                <p class="font-bold text-amber-950">Regímenes sin su comida en Administración → Comidas: esas habitaciones no reciben esa comida.</p>
                <ul class="list-disc pl-6 text-sm font-semibold">
                    @foreach ($alertas['sinComida'] as $s)
                        <li>{{ \App\Models\Producto::etiquetaTipo($s->tipo ?? \App\Models\Producto::DESAYUNO) }} · artículo del ICG {{ $s->articulo_icg ?? 'sin código' }}{{ $s->regimen ? ' ('.$s->regimen.')' : '' }} · {{ $s->habitaciones }} habitación(es). Crea la comida de ese tipo con ese artículo.</li>
                    @endforeach
                </ul>
            @endif
            @if ($alertas['porConciliar']->isNotEmpty())
                <p class="font-bold text-amber-950">Contingencias por conciliar (la habitación ya tiene su ticket): {{ $alertas['porConciliar']->count() }}</p>
                <ul class="list-disc pl-6 text-sm font-semibold">
                    @foreach ($alertas['porConciliar'] as $t)
                        <li>Habitación {{ $t->habitacion }} · contingencia <span class="font-mono">{{ $t->codigo }}</span> → ticket <span class="font-mono">{{ $t->conciliadaCon?->codigo }}</span></li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <section class="space-y-2" aria-labelledby="a-pagar">
        <h2 id="a-pagar" class="text-lg font-extrabold">A pagar por restaurante</h2>
        <div class="overflow-x-auto rounded-2xl border border-stone-200 bg-white">
            <table class="reporte">
                <thead><tr><th>Restaurante</th><th class="n">Desayunos</th><th class="n">Consumos USD</th><th class="n">Ajustes USD</th><th class="n">Total USD</th><th class="n">Pagado USD</th><th class="n">Pendiente USD</th></tr></thead>
                <tbody>
                    @foreach ($aPagar as $r)
                        <tr><td>{{ $r->restaurante }}</td><td class="n">{{ $r->desayunos }}</td><td class="n">{{ $d($r->costo_usd) }}</td><td class="n">{{ $d($r->ajustes_usd) }}</td><td class="n">{{ $d($r->total_usd) }}</td><td class="n">{{ $d($r->pagado_usd) }}</td><td class="n">{{ $d($r->pendiente_usd) }}</td></tr>
                    @endforeach
                    <tr class="total"><td>Total de la semana</td><td class="n">{{ $totalAPagar->desayunos }}</td><td class="n">{{ $d($totalAPagar->costo_usd) }}</td><td class="n">{{ $d($totalAPagar->ajustes_usd) }}</td><td class="n">{{ $d($totalAPagar->total_usd) }}</td><td class="n">{{ $d($totalAPagar->pagado_usd) }}</td><td class="n">{{ $d($totalAPagar->pendiente_usd) }}</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="space-y-2" aria-labelledby="por-tipo">
        <h2 id="por-tipo" class="text-lg font-extrabold">Por tipo de ticket</h2>
        <div class="overflow-x-auto rounded-2xl border border-stone-200 bg-white">
            <table class="reporte">
                <thead><tr><th>Tipo</th><th class="n">Desayunos</th><th class="n">Costo USD</th><th class="n">Precio de referencia USD</th></tr></thead>
                <tbody>
                    @foreach ($porTipo as $p)
                        <tr><td>{{ $p->tipo }}</td><td class="n">{{ $p->desayunos }}</td><td class="n">{{ $d($p->costo_usd) }}</td><td class="n">{{ $d($p->precio_usd) }}</td></tr>
                    @endforeach
                    <tr class="total"><td>Total de la semana</td><td class="n">{{ $porTipo->sum('desayunos') }}</td><td class="n">{{ $d(\App\Support\Dinero::sumar(...$porTipo->pluck('costo_usd')->all())) }}</td><td class="n">{{ $d(\App\Support\Dinero::sumar(...$porTipo->pluck('precio_usd')->all())) }}</td></tr>
                </tbody>
            </table>
        </div>
        <p class="text-sm font-semibold text-stone-600">Todos se pagan igual al restaurante; solo se separan para saber cuánto fue cortesía, contingencia o personal interno.</p>
    </section>

    <section class="space-y-2" aria-labelledby="cuadre">
        <h2 id="cuadre" class="text-lg font-extrabold">Cuadre de desayunos</h2>
        <div class="grid gap-3 sm:grid-cols-3">
            @include('tableros.cifra', ['titulo' => 'Entregados y aprobados', 'valor' => (int) $totalAPagar->desayunos])
            @include('tableros.cifra', ['titulo' => 'Contingencias por aprobar', 'valor' => $pendientes->desayunos, 'detalle' => $pendientes->lineas.' línea(s)'])
            @include('tableros.cifra', ['titulo' => 'No consumidos, a favor del hotel', 'valor' => $noConsumidos->sum('desayunos'), 'detalle' => 'Al costo: USD '.$d(\App\Support\Dinero::sumar(...$noConsumidos->pluck('usd')->all()))])
        </div>
        <p class="text-sm font-semibold text-stone-600">No consumidos: de las tarjetas que vencieron esta semana por check-out. Solo información, no se pagan.</p>
    </section>

    <section class="space-y-2" aria-labelledby="por-anio">
        <h2 id="por-anio" class="text-lg font-extrabold">Últimas 12 semanas</h2>
        <div class="overflow-x-auto rounded-2xl border border-stone-200 bg-white">
            <table class="reporte">
                <thead><tr><th>Semana</th><th class="n">Desayunos</th><th class="n">Costo USD</th></tr></thead>
                <tbody>
                    @foreach ($anio as $m)
                        <tr @class(['font-extrabold' => $m->codigo === $periodo->codigo])><td>{{ $m->codigo }} · {{ $m->descripcion }}</td><td class="n">{{ $m->desayunos }}</td><td class="n">{{ $d($m->costo_usd) }}</td></tr>
                    @endforeach
                    <tr class="total"><td>Total de las 12 semanas</td><td class="n">{{ $anio->sum('desayunos') }}</td><td class="n">{{ $d(\App\Support\Dinero::sumar(...$anio->pluck('costo_usd')->all())) }}</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel space-y-3" aria-labelledby="buscar-reserva">
        <h2 id="buscar-reserva" class="text-lg font-extrabold">Buscar por reserva</h2>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <input type="hidden" name="periodo" value="{{ $periodo->codigo }}">
            <div>
                <label for="reserva" class="etiqueta">Número de reserva</label>
                <input id="reserva" name="reserva" value="{{ $numero }}" inputmode="numeric" maxlength="30" class="campo" autocomplete="off">
            </div>
            <button type="submit" class="btn btn-secundario px-4">Buscar</button>
        </form>
        @if (filled($numero))
            @if (! $reserva)
                <p class="font-bold text-stone-700">No hay tarjetas emitidas para la reserva {{ $numero }}.</p>
            @else
                <p class="font-semibold">
                    Reserva {{ $reserva['reserva']->num_reserva }}{{ filled($reserva['reserva']->nombre_pagador) ? ' · '.$reserva['reserva']->nombre_pagador : '' }} ·
                    @foreach ($reserva['tarjetas'] as $t)
                        tarjeta <span class="font-mono">{{ $t->codigo }}</span> ({{ $t->estado }}{{ $t->desayunos_no_consumidos ? ', '.$t->desayunos_no_consumidos.' no consumidos' : '' }})@if (! $loop->last), @endif
                    @endforeach
                </p>
                <div class="overflow-x-auto rounded-2xl border border-stone-200 bg-white">
                    <table class="reporte">
                        <thead><tr><th>Día</th><th>Restaurante</th><th class="n">Desayunos</th><th class="n">Costo USD</th></tr></thead>
                        <tbody>
                            @forelse ($reserva['entregas'] as $e)
                                <tr><td>{{ \Illuminate\Support\Carbon::parse($e->dia)->format('d/m/Y') }}</td><td>{{ $e->restaurante }}</td><td class="n">{{ $e->desayunos }}</td><td class="n">{{ $d($e->costo_usd) }}</td></tr>
                            @empty
                                <tr><td colspan="4">Sin desayunos entregados.</td></tr>
                            @endforelse
                            <tr class="total"><td>Total entregado</td><td></td><td class="n">{{ $reserva['entregas']->sum('desayunos') }}</td><td></td></tr>
                            <tr class="total"><td>No consumidos</td><td></td><td class="n">{{ $reserva['tarjetas']->sum('desayunos_no_consumidos') }}</td><td></td></tr>
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </section>

    {{-- Fase 4.8: los restaurantes corrigen sus entregas sin aprobación del hotel; aquí se ven. --}}
    <section class="space-y-2" aria-labelledby="correcciones">
        <h2 id="correcciones" class="text-lg font-extrabold">Correcciones de la semana</h2>
        @if ($correcciones->isEmpty())
            <p class="panel text-stone-600">Ninguna.</p>
        @else
            <table class="tabla">
                <thead><tr><th>Cuándo</th><th>Restaurante</th><th>Código</th><th>Corrección</th><th>Motivo</th><th>Por</th></tr></thead>
                <tbody>
                    @foreach ($correcciones as $h)
                        <tr>
                            <td class="tabla-titulo">{{ $h->created_at->format('d/m/Y H:i') }}</td>
                            <td data-label="Restaurante"><span>{{ $h->restaurante?->nombre }}</span></td>
                            <td data-label="Código"><span class="font-mono">{{ $h->consumo?->linea?->tarjeta?->codigo }}</span></td>
                            <td data-label="Corrección"><span>{{ $h->accion === \App\Models\CorreccionConsumo::ANULAR ? 'Anulada: '.$h->productoAntes?->nombre : $h->productoAntes?->nombre.' → '.$h->productoDespues?->nombre }}</span></td>
                            <td data-label="Motivo"><span>{{ $h->motivo }}</span></td>
                            <td data-label="Por"><span>{{ $h->usuario?->name }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $correcciones->links('components.paginacion') }}
        @endif
    </section>

    <section class="space-y-2" aria-labelledby="rechazos">
        <h2 id="rechazos" class="text-lg font-extrabold">Rechazos de la semana</h2>
        @if ($rechazos->isEmpty())
            <p class="panel text-stone-600">Ninguno.</p>
        @else
            <table class="tabla">
                <thead><tr><th>Momento</th><th>Código</th><th>Motivo</th><th>Restaurante</th><th>Origen</th></tr></thead>
                <tbody>
                    @foreach ($rechazos as $r)
                        <tr>
                            <td class="tabla-titulo">{{ $r->momento->format('d/m/Y H:i') }}</td>
                            <td data-label="Código"><span class="font-mono">{{ $r->codigo_leido }}</span></td>
                            <td data-label="Motivo"><span>{{ $r->motivo }}</span></td>
                            <td data-label="Restaurante"><span>{{ $r->restaurante?->nombre ?? '—' }}</span></td>
                            <td data-label="Origen"><span>{{ $r->origen }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $rechazos->links('components.paginacion') }}
        @endif
    </section>

</x-layouts.app>
