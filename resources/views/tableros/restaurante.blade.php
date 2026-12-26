{{-- Tablero del restaurante (SPEC §5.2): solo su restaurante; nunca el precio de venta ni el nombre del huésped. --}}
@php $d = fn ($v) => \App\Support\Dinero::formato($v); @endphp
<x-layouts.app titulo="Tablero">
    <x-encabezado :titulo="'Tablero · '.$restaurante->nombre" :subtitulo="'Semana '.$periodo->codigo.' · '.$periodo->descripcion().' · cifras en vivo, en USD'">
        <a href="{{ route('restaurante.tablero.pdf', ['periodo' => $periodo->codigo]) }}" class="btn btn-primario px-4">Imprimir (PDF)</a>
    </x-encabezado>

    @include('tableros.selector')

    <section aria-label="Resumen de la semana" class="grid gap-3 sm:grid-cols-3">
        @include('tableros.cifra', ['titulo' => 'Desayunos entregados', 'valor' => $resumen->desayunos])
        @include('tableros.cifra', ['titulo' => 'Costo', 'valor' => 'USD '.$d($resumen->costo_usd)])
        @include('tableros.cifra', ['titulo' => 'Contingencias por aprobar', 'valor' => $pendientes->desayunos, 'detalle' => $pendientes->lineas.' línea(s)'])
    </section>

    <section class="space-y-2" aria-labelledby="por-tipo">
        <h2 id="por-tipo" class="text-lg font-extrabold">Por tipo de ticket</h2>
        <div class="overflow-x-auto rounded-2xl border border-stone-200 bg-white">
            <table class="reporte">
                <thead><tr><th>Tipo</th><th class="n">Desayunos</th><th class="n">Costo USD</th></tr></thead>
                <tbody>
                    @foreach ($porTipo as $p)
                        <tr><td>{{ $p->tipo }}</td><td class="n">{{ $p->desayunos }}</td><td class="n">{{ $d($p->costo_usd) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="space-y-2" aria-labelledby="por-dia">
        <h2 id="por-dia" class="text-lg font-extrabold">Por día</h2>
        <div class="overflow-x-auto rounded-2xl border border-stone-200 bg-white">
            <table class="reporte">
                <thead><tr><th>Día</th><th class="n">Entregas</th><th class="n">Desayunos</th><th class="n">Costo USD</th></tr></thead>
                <tbody>
                    @forelse ($dias as $r)
                        <tr><td>{{ \Illuminate\Support\Carbon::parse($r->dia)->format('d/m/Y') }}</td><td class="n">{{ $r->entregas }}</td><td class="n">{{ $r->desayunos }}</td><td class="n">{{ $d($r->costo_usd) }}</td></tr>
                    @empty
                        <tr><td colspan="4">Sin entregas en la semana.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $dias->links('components.paginacion') }}
    </section>

    @include('tableros._proyeccion')

</x-layouts.app>
