{{-- Tablero del restaurante (SPEC §5.2): solo su restaurante; nunca el precio de venta ni el nombre del huésped. --}}
@php $d = fn ($v) => \App\Support\Reportes\Reporte::dinero($v); @endphp
<x-layouts.app titulo="Tablero">
    <x-encabezado :titulo="'Tablero · '.$restaurante->nombre" :subtitulo="'Periodo '.$periodo->codigo.' · '.($periodo->estaCerrado() ? 'Cerrado' : 'Abierto, cifras en vivo')">
        <a href="{{ route('restaurante.tablero.pdf', ['periodo' => $periodo->codigo]) }}" class="btn btn-primario px-4">Imprimir (PDF)</a>
    </x-encabezado>

    @include('tableros.selector')

    <section aria-label="Resumen del periodo" class="grid gap-3 sm:grid-cols-3">
        @include('tableros.cifra', ['titulo' => 'Desayunos entregados', 'valor' => $resumen->desayunos])
        @include('tableros.cifra', ['titulo' => 'Costo', 'valor' => 'USD '.$d($resumen->costo_usd), 'detalle' => 'Bs '.$d($resumen->costo_bs)])
        @include('tableros.cifra', ['titulo' => 'Contingencias por aprobar', 'valor' => $pendientes->desayunos, 'detalle' => $pendientes->lineas.' línea(s)'])
    </section>

    <section class="space-y-2" aria-labelledby="por-dia">
        <h2 id="por-dia" class="text-lg font-extrabold">Por día</h2>
        <div class="overflow-x-auto rounded-2xl border border-stone-200 bg-white">
            <table class="reporte">
                <thead><tr><th>Día</th><th class="n">Entregas</th><th class="n">Desayunos</th><th class="n">Costo USD</th><th class="n">Tasa</th><th class="n">Costo Bs</th></tr></thead>
                <tbody>
                    @forelse ($dias as $r)
                        <tr><td>{{ \Illuminate\Support\Carbon::parse($r->dia)->format('d/m/Y') }}</td><td class="n">{{ $r->entregas }}</td><td class="n">{{ $r->desayunos }}</td><td class="n">{{ $d($r->costo_usd) }}</td><td class="n">{{ \App\Support\Reportes\Reporte::tasa($r->tasa) }}</td><td class="n">{{ $d($r->costo_bs) }}</td></tr>
                    @empty
                        <tr><td colspan="6">Sin entregas en el periodo.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $dias->links('components.paginacion') }}
    </section>

    <p class="text-sm font-semibold text-stone-600">Los reportes de los periodos cerrados están en <a href="{{ route('restaurante.reportes.index') }}" class="underline">Reportes</a>.</p>
</x-layouts.app>
