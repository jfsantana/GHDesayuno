{{-- Tabla de un reporte: la usan la pantalla y el PDF. $indice: posición del formato en cada columna. --}}
<table class="reporte">
    <thead>
        <tr>
            @foreach ($columnas as $c)
                <th @class(['n' => \App\Support\Reportes\Reporte::esNumerica($c[$indice])]) scope="col">{{ $c[0] }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse ($filas as $fila)
            <tr>
                @foreach ($fila as $i => $celda)
                    <td @class(['n' => \App\Support\Reportes\Reporte::esNumerica($columnas[$i][$indice])])>{{ $celda }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($columnas) }}">Sin movimientos en el periodo.</td></tr>
        @endforelse
        @foreach ($totales as $fila)
            <tr class="total">
                @foreach ($fila as $i => $celda)
                    <td @class(['n' => \App\Support\Reportes\Reporte::esNumerica($columnas[$i][$indice])])>{{ $celda }}</td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
