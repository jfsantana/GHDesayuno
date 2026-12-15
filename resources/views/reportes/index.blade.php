{{-- Periodos cerrados con reportes (Fase 3.2). --}}
<x-layouts.app titulo="Reportes">
    <x-encabezado titulo="Reportes" subtitulo="Los reportes se generan solos al cerrar cada periodo, a las 00:00 del día 1." />

    @if ($periodos->isEmpty())
        <p class="panel text-stone-600">Todavía no hay periodos cerrados.</p>
    @else
        <table class="tabla">
            <thead><tr><th>Periodo</th><th>Cerrado</th><th><span class="sr-only">Reportes</span></th></tr></thead>
            <tbody>
                @foreach ($periodos as $p)
                    <tr>
                        <td class="tabla-titulo">{{ $p->codigo }}</td>
                        <td data-label="Cerrado"><span>{{ $p->cerrado_en?->format('d/m/Y H:i') }}</span></td>
                        <td class="tabla-acciones"><a href="{{ route($prefijo.'.reportes.show', $p) }}" class="btn btn-secundario px-4">Ver reportes</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        {{ $periodos->links('components.paginacion') }}
    @endif
</x-layouts.app>
