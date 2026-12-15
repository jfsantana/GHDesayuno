{{-- Entregas de contingencia por aprobar (SPEC §9b paso 4). --}}
<x-layouts.app titulo="Contingencia">
    <x-encabezado titulo="Entregas de contingencia" subtitulo="Lo que no se aprueba no se paga. Lo pendiente al cierre del mes queda fuera del reporte." />
    @error('contingencia') <p role="alert" class="panel font-bold text-red-800">{{ $message }}</p> @enderror

    <section class="space-y-3" aria-labelledby="por-aprobar">
        <h2 id="por-aprobar" class="text-lg font-extrabold">Por aprobar</h2>
        @forelse ($pendientes as $c)
            <article class="panel space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="text-lg font-extrabold">{{ $c->cantidad }} desayuno(s) · {{ $c->restaurante->nombre }}</p>
                        <p class="text-sm font-semibold text-stone-600">
                            Entregado el {{ $c->entregado_en->format('d/m/Y H:i') }} · tarjeta <span class="font-mono">{{ $c->tarjeta->codigo }}</span> · {{ $c->tarjeta->reserva?->nombre_titular }}
                        </p>
                    </div>
                    <p class="text-sm font-semibold text-stone-600">Cargada por {{ $c->cargador?->name }} el {{ $c->created_at->format('d/m/Y H:i') }}</p>
                </div>
                <div class="grid gap-2 sm:grid-cols-2">
                    <form method="POST" action="{{ route('admin.contingencia.aprobar', $c) }}">
                        @csrf
                        <button type="submit" class="btn btn-primario min-h-12 w-full">Aprobar</button>
                    </form>
                    <form method="POST" action="{{ route('admin.contingencia.rechazar', $c) }}">
                        @csrf
                        <button type="submit" class="btn btn-peligro min-h-12 w-full">Rechazar</button>
                    </form>
                </div>
            </article>
        @empty
            <p class="panel text-stone-600">No hay entregas de contingencia por aprobar.</p>
        @endforelse
        {{ $pendientes->links('components.paginacion') }}
    </section>

    <section class="space-y-3" aria-labelledby="decididas">
        <h2 id="decididas" class="text-lg font-extrabold">Decididas</h2>
        @if ($decididas->isEmpty())
            <p class="panel text-stone-600">Ninguna.</p>
        @else
            <table class="tabla">
                <thead><tr><th>Entrega</th><th>Restaurante</th><th>Tarjeta</th><th>Desayunos</th><th>Estado</th></tr></thead>
                <tbody>
                    @foreach ($decididas as $c)
                        <tr>
                            <td class="tabla-titulo">{{ $c->entregado_en->format('d/m/Y H:i') }}</td>
                            <td data-label="Restaurante"><span>{{ $c->restaurante->nombre }}</span></td>
                            <td data-label="Tarjeta"><span class="font-mono">{{ $c->tarjeta->codigo }}</span></td>
                            <td data-label="Desayunos"><span>{{ $c->cantidad }}</span></td>
                            <td data-label="Estado"><span>{{ $c->nombreEstado() }} por {{ $c->decisor?->name }} el {{ $c->decidido_en?->format('d/m/Y H:i') }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $decididas->links('components.paginacion') }}
        @endif
    </section>
</x-layouts.app>
