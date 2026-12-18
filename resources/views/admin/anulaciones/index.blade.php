{{-- Anulaciones: solicitudes por decidir (administrador: tickets por habitación; gerente: tickets manuales) y anuladas por el ICG. --}}
<x-layouts.app titulo="Anulaciones">
    <x-encabezado titulo="Anulaciones" :subtitulo="($gerente ? 'Tickets manuales. ' : 'Tickets por habitación. ').'Lo consumido se mantiene siempre; al anular, el ticket ya no entrega más desayunos.'" />

    <section class="space-y-3" aria-labelledby="pendientes">
        <h2 id="pendientes" class="text-lg font-extrabold">Solicitudes por decidir</h2>
        @forelse ($pendientes as $tarjeta)
            <article class="panel space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="font-mono text-xl font-extrabold tracking-widest">{{ $tarjeta->codigo }}</p>
                        @if ($tarjeta->esManual())
                            <p class="text-sm font-semibold text-stone-600">{{ $tarjeta->nombreTipo() }} · {{ $tarjeta->beneficiario?->nombre }}</p>
                        @else
                            <p class="text-sm font-semibold text-stone-600">Reserva {{ $tarjeta->reserva?->num_reserva }} · {{ $tarjeta->reserva?->nombre_titular }}</p>
                        @endif
                    </div>
                    <p class="text-sm font-semibold text-stone-600">Pedida por {{ $tarjeta->solicitante?->name }} el {{ $tarjeta->anulacion_solicitada_en?->format('d/m/Y H:i') }}</p>
                </div>
                <p class="font-semibold">Motivo: {{ $tarjeta->motivo_anulacion }}</p>
                <div class="grid gap-2 sm:grid-cols-2">
                    <form method="POST" action="{{ route($ruta.'.anulaciones.aprobar', $tarjeta) }}">
                        @csrf
                        <button type="submit" class="btn btn-peligro min-h-12 w-full">Aprobar: anular el ticket</button>
                    </form>
                    <form method="POST" action="{{ route($ruta.'.anulaciones.rechazar', $tarjeta) }}">
                        @csrf
                        <button type="submit" class="btn btn-secundario min-h-12 w-full">Rechazar: sigue activa</button>
                    </form>
                </div>
            </article>
        @empty
            <p class="panel text-stone-600">No hay solicitudes de anulación.</p>
        @endforelse
        {{ $pendientes->links('components.paginacion') }}
    </section>

    @if ($porIcg)
    <section class="space-y-3" aria-labelledby="por-icg">
        <h2 id="por-icg" class="text-lg font-extrabold">Anuladas porque la reserva se canceló en el ICG</h2>
        @if ($porIcg->isEmpty())
            <p class="panel text-stone-600">Ninguna.</p>
        @else
            <table class="tabla">
                <thead><tr><th>Tarjeta</th><th>Reserva</th><th>Anulada</th></tr></thead>
                <tbody>
                    @foreach ($porIcg as $tarjeta)
                        <tr>
                            <td class="tabla-titulo font-mono">{{ $tarjeta->codigo }}</td>
                            <td data-label="Reserva"><span>{{ $tarjeta->reserva->num_reserva }} · {{ $tarjeta->reserva->nombre_titular }}</span></td>
                            <td data-label="Anulada"><span>{{ $tarjeta->anulada_en?->format('d/m/Y H:i') }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $porIcg->links('components.paginacion') }}
        @endif
    </section>
    @endif
</x-layouts.app>
