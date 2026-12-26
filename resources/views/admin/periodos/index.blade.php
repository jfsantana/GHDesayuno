<x-layouts.app titulo="Periodos">
    <x-encabezado titulo="Periodos" subtitulo="Semanas de lunes a domingo. Solo agrupan las entregas para consultarlas: no se cierran." />

    <table class="tabla">
        <thead>
            <tr>
                <th>Semana</th>
                <th>Días</th>
                <th>Desayunos entregados</th>
                <th>Costo USD</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($periodos as $periodo)
                <tr>
                    <td class="tabla-titulo">{{ $periodo->codigo }}</td>
                    <td data-label="Días"><span>{{ $periodo->descripcion() }}</span></td>
                    <td data-label="Desayunos entregados"><span class="tabular-nums">{{ $periodo->desayunos }}</span></td>
                    <td data-label="Costo USD"><span class="tabular-nums">{{ \App\Support\Dinero::formato($periodo->costo_usd) }}</span></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $periodos->links('components.paginacion') }}
</x-layouts.app>
