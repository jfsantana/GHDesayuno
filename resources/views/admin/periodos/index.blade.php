<x-layouts.app titulo="Periodos">
    <x-encabezado titulo="Periodos" :subtitulo="'Año '.$anio.'. Cada periodo se cierra solo a las 00:00 del primer día del mes siguiente.'" />

    <table class="tabla">
        <thead>
            <tr>
                <th>Periodo</th>
                <th>Estado</th>
                <th>Comidas entregadas</th>
                <th>Cierre</th>
                <th><span class="sr-only">Reportes</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($meses as $mes)
                @php $periodo = $mes['periodo']; @endphp
                <tr>
                    <td class="tabla-titulo">{{ $mes['fecha']->format('Y-m') }} <span class="text-sm font-semibold text-stone-500">{{ ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'][$mes['fecha']->month - 1] }}</span></td>
                    <td data-label="Estado">
                        @if ($periodo)
                            <x-estado :activo="! $periodo->estaCerrado()" si="Abierto" no="Cerrado" />
                        @else
                            <span class="text-stone-500">{{ $mes['futuro'] ? 'Por abrir' : 'Sin movimientos' }}</span>
                        @endif
                    </td>
                    <td data-label="Comidas entregadas"><span>{{ $periodo?->entregas ?? 0 }}</span></td>
                    <td data-label="Cierre">
                        <span>
                            @if ($periodo?->estaCerrado())
                                {{ $periodo->cerrado_en?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}
                            @else
                                {{ $mes['fecha']->copy()->addMonth()->format('d/m/Y') }} 00:00 (automático)
                            @endif
                        </span>
                    </td>
                    <td class="tabla-acciones">
                        @if ($periodo?->estaCerrado())
                            <a href="{{ route('admin.reportes.show', $periodo) }}" class="btn btn-secundario px-4">Ver reportes</a>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($anterior || $siguiente)
        <nav aria-label="Años" class="flex items-center justify-between gap-2">
            @if ($anterior)
                <a href="{{ route('admin.periodos.index', ['anio' => $anterior]) }}" class="btn btn-secundario px-4" rel="prev">‹ {{ $anterior }}</a>
            @else
                <span></span>
            @endif
            @if ($siguiente)
                <a href="{{ route('admin.periodos.index', ['anio' => $siguiente]) }}" class="btn btn-secundario px-4" rel="next">{{ $siguiente }} ›</a>
            @endif
        </nav>
    @endif
</x-layouts.app>
