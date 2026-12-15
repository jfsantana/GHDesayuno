{{-- Tablero del hotel (Indicadores): SPEC §6, DECISIONES §2.24. Solo consulta. --}}
@php $d = fn ($v) => \App\Support\Reportes\Reporte::dinero($v); @endphp
<x-layouts.app titulo="Indicadores">
    <x-encabezado titulo="Indicadores" :subtitulo="'Periodo '.$periodo->codigo.' · '.($periodo->estaCerrado() ? 'Cerrado' : 'Abierto, cifras en vivo')">
        <a href="{{ route($prefijo.'.indicadores.pdf', ['periodo' => $periodo->codigo]) }}" class="btn btn-primario px-4">Imprimir (PDF)</a>
    </x-encabezado>

    @include('tableros.selector')

    <section aria-label="Resumen del periodo" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @include('tableros.cifra', ['titulo' => 'Desayunos entregados', 'valor' => $resumen->desayunos])
        @include('tableros.cifra', ['titulo' => 'Costo', 'valor' => 'USD '.$d($resumen->costo_usd), 'detalle' => 'Bs '.$d($resumen->costo_bs)])
        @include('tableros.cifra', ['titulo' => 'Precio de referencia', 'valor' => 'USD '.$d($resumen->precio_usd), 'detalle' => 'Bs '.$d($resumen->precio_bs)])
        @include('tableros.cifra', ['titulo' => 'Diferencia (precio - costo)', 'valor' => 'USD '.$d($resumen->dif_usd), 'detalle' => 'Bs '.$d($resumen->dif_bs)])
    </section>

    @if ($alertas['anuladas']->isNotEmpty() || $alertas['sinDerecho']->isNotEmpty())
        <section class="space-y-2 rounded-2xl border-2 border-amber-500 bg-amber-50 p-4" aria-labelledby="alertas">
            <h2 id="alertas" class="text-lg font-extrabold text-amber-950">Alertas</h2>
            @if ($alertas['anuladas']->isNotEmpty())
                <p class="font-bold text-amber-950">Anuladas este mes porque la reserva se canceló en el ICG: {{ $alertas['anuladas']->count() }}</p>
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
        </section>
    @endif

    <section class="space-y-2" aria-labelledby="a-pagar">
        <h2 id="a-pagar" class="text-lg font-extrabold">A pagar por restaurante</h2>
        <div class="overflow-x-auto rounded-2xl border border-stone-200 bg-white">
            <table class="reporte">
                <thead><tr><th>Restaurante</th><th class="n">Desayunos</th><th class="n">Consumos USD</th><th class="n">Consumos Bs</th><th class="n">Ajustes USD</th><th class="n">Ajustes Bs</th><th class="n">Total USD</th><th class="n">Total Bs</th></tr></thead>
                <tbody>
                    @foreach ($aPagar as $r)
                        <tr><td>{{ $r->restaurante }}</td><td class="n">{{ $r->desayunos }}</td><td class="n">{{ $d($r->costo_usd) }}</td><td class="n">{{ $d($r->costo_bs) }}</td><td class="n">{{ $d($r->ajustes_usd) }}</td><td class="n">{{ $d($r->ajustes_bs) }}</td><td class="n">{{ $d($r->total_usd) }}</td><td class="n">{{ $d($r->total_bs) }}</td></tr>
                    @endforeach
                    <tr class="total"><td>Total del periodo</td><td class="n">{{ (int) $totalAPagar->desayunos }}</td><td class="n">{{ $d($totalAPagar->costo_usd) }}</td><td class="n">{{ $d($totalAPagar->costo_bs) }}</td><td class="n">{{ $d($totalAPagar->ajustes_usd) }}</td><td class="n">{{ $d($totalAPagar->ajustes_bs) }}</td><td class="n">{{ $d($totalAPagar->total_usd) }}</td><td class="n">{{ $d($totalAPagar->total_bs) }}</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="space-y-2" aria-labelledby="cuadre">
        <h2 id="cuadre" class="text-lg font-extrabold">Cuadre de desayunos</h2>
        <div class="grid gap-3 sm:grid-cols-3">
            @include('tableros.cifra', ['titulo' => 'Entregados y aprobados', 'valor' => (int) $totalAPagar->desayunos])
            @include('tableros.cifra', ['titulo' => 'Contingencias por aprobar', 'valor' => $pendientes->desayunos, 'detalle' => $pendientes->lineas.' línea(s)'])
            @include('tableros.cifra', ['titulo' => 'No consumidos, a favor del hotel', 'valor' => $noConsumidos->sum('desayunos'), 'detalle' => 'Al costo: USD '.$d($noConsumidos->reduce(fn ($s, $n) => \App\Support\Reportes\Reporte::sumar($s, $n['usd']), '0'))])
        </div>
        <p class="text-sm font-semibold text-stone-600">No consumidos: de las tarjetas que vencieron este mes por check-out. Solo información, no se pagan.</p>
    </section>

    <section class="space-y-2" aria-labelledby="por-anio">
        <h2 id="por-anio" class="text-lg font-extrabold">Año {{ $periodo->anio }}</h2>
        <div class="overflow-x-auto rounded-2xl border border-stone-200 bg-white">
            <table class="reporte">
                <thead><tr><th>Periodo</th><th class="n">Desayunos</th><th class="n">Costo USD</th><th class="n">Costo Bs</th></tr></thead>
                <tbody>
                    @foreach ($anio as $m)
                        <tr @class(['font-extrabold' => $m->codigo === $periodo->codigo])><td>{{ $m->codigo }}</td><td class="n">{{ $m->desayunos }}</td><td class="n">{{ $d($m->costo_usd) }}</td><td class="n">{{ $d($m->costo_bs) }}</td></tr>
                    @endforeach
                    <tr class="total"><td>Total del año</td><td class="n">{{ $anio->sum('desayunos') }}</td><td class="n">{{ $d(\App\Support\Reportes\Reporte::sumar(...$anio->pluck('costo_usd')->all())) }}</td><td class="n">{{ $d(\App\Support\Reportes\Reporte::sumar(...$anio->pluck('costo_bs')->all())) }}</td></tr>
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
                        <thead><tr><th>Día</th><th>Restaurante</th><th class="n">Desayunos</th><th class="n">Costo USD</th><th class="n">Costo Bs</th></tr></thead>
                        <tbody>
                            @forelse ($reserva['entregas'] as $e)
                                <tr><td>{{ \Illuminate\Support\Carbon::parse($e->dia)->format('d/m/Y') }}</td><td>{{ $e->restaurante }}</td><td class="n">{{ $e->desayunos }}</td><td class="n">{{ $d($e->costo_usd) }}</td><td class="n">{{ $d($e->costo_bs) }}</td></tr>
                            @empty
                                <tr><td colspan="5">Sin desayunos entregados.</td></tr>
                            @endforelse
                            <tr class="total"><td>Total entregado</td><td></td><td class="n">{{ $reserva['entregas']->sum('desayunos') }}</td><td></td><td></td></tr>
                            <tr class="total"><td>No consumidos</td><td></td><td class="n">{{ $reserva['tarjetas']->sum('desayunos_no_consumidos') }}</td><td></td><td></td></tr>
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </section>

    <section class="space-y-2" aria-labelledby="rechazos">
        <h2 id="rechazos" class="text-lg font-extrabold">Rechazos del periodo</h2>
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

    <section class="space-y-2" aria-labelledby="tasas">
        <h2 id="tasas" class="text-lg font-extrabold">Historial de tasas del ICG</h2>
        @if ($tasas->isEmpty())
            <p class="panel text-stone-600">Todavía no hay tasas.</p>
        @else
            <table class="tabla">
                <thead><tr><th>Fecha</th><th>Tasa (Bs por USD)</th><th>Origen</th></tr></thead>
                <tbody>
                    @foreach ($tasas as $t)
                        <tr>
                            <td class="tabla-titulo">{{ $t->fecha->format('d/m/Y') }}</td>
                            <td data-label="Tasa"><span class="tabular-nums">{{ \App\Support\Reportes\Reporte::tasa($t->tasa) }}</span></td>
                            <td data-label="Origen"><span>{{ $t->origen }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $tasas->links('components.paginacion') }}
        @endif
    </section>
</x-layouts.app>
