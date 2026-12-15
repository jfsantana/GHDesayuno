{{-- Reporte en pantalla: paginado, con el total de la página y el total general del periodo (CLAUDE.md). --}}
@php
    $titulo = \App\Support\Reportes\Reporte::titulo($reporte->tipo);
    $parametros = array_filter([$reporte->periodo->id, $reporte->tipo, $reporte->restaurante?->id]);
@endphp
<x-layouts.app :titulo="$titulo">
    <x-encabezado :titulo="$titulo.' · '.$reporte->periodo->codigo" :subtitulo="$reporte->restaurante?->nombre ?? 'Todos los restaurantes'">
        <div class="flex gap-2">
            <a href="{{ route($prefijo.'.reportes.show', $reporte->periodo) }}" class="btn btn-secundario px-4">‹ Reportes</a>
            <a href="{{ route($prefijo.'.reportes.pdf', $parametros) }}" class="btn btn-primario px-4">Descargar PDF</a>
        </div>
    </x-encabezado>

    <div class="overflow-x-auto rounded-2xl border border-stone-200 bg-white">
        @include('reportes.tabla', ['columnas' => $reporte->columnas(), 'filas' => collect($filas->items())->map(fn ($f) => $reporte->fila($f)), 'totales' => $totales, 'indice' => 2])
    </div>
    {{ $filas->links('components.paginacion') }}

    @foreach ($secciones as $s)
        <section class="space-y-2">
            <h2 class="text-lg font-extrabold">{{ $s['titulo'] }}</h2>
            <div class="overflow-x-auto rounded-2xl border border-stone-200 bg-white">
                @include('reportes.tabla', ['columnas' => $s['columnas'], 'filas' => $s['filas'], 'totales' => [], 'indice' => 1])
            </div>
            @isset($s['nota']) <p class="text-sm font-semibold text-stone-600">{{ $s['nota'] }}</p> @endisset
        </section>
    @endforeach
</x-layouts.app>
