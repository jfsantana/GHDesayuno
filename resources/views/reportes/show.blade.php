{{-- Reportes de un periodo cerrado (Fase 3.2). --}}
<x-layouts.app :titulo="'Reportes '.$periodo->codigo">
    <x-encabezado :titulo="'Reportes del periodo '.$periodo->codigo" :subtitulo="'Cerrado automáticamente el '.$periodo->cerrado_en?->format('d/m/Y H:i').'.'">
        <a href="{{ route($prefijo.'.reportes.index') }}" class="btn btn-secundario px-4">‹ Periodos</a>
    </x-encabezado>
    @error('reporte') <p role="alert" class="panel font-bold text-red-800">{{ $message }}</p> @enderror

    @if ($hotel->isNotEmpty())
        <section class="space-y-3" aria-labelledby="del-hotel">
            <h2 id="del-hotel" class="text-lg font-extrabold">Del hotel</h2>
            @foreach ($hotel as $corte)
                @include('reportes.fila-corte', ['corte' => $corte])
            @endforeach
        </section>
    @endif

    @foreach ($restaurantes as $cortes)
        <section class="space-y-3" aria-label="{{ $cortes->first()->restaurante->nombre }}">
            <h2 class="text-lg font-extrabold">{{ $cortes->first()->restaurante->nombre }}</h2>
            @foreach ($cortes->sortBy(fn ($c) => array_search($c->tipo, \App\Models\CorteReporte::TIPOS_RESTAURANTE, true)) as $corte)
                @include('reportes.fila-corte', ['corte' => $corte])
            @endforeach
        </section>
    @endforeach

    @if ($hotel->isEmpty() && $restaurantes->isEmpty())
        <p class="panel text-stone-600">Este periodo no tiene reportes.</p>
    @endif
</x-layouts.app>
