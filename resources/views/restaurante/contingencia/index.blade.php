{{-- Entregas de contingencia del restaurante (SPEC §9b). Solo código: nunca el titular ni la reserva (regla 7e). --}}
<x-layouts.app titulo="Contingencia">
    <x-encabezado titulo="Entregas de contingencia" subtitulo="Para cuando el sistema no responde: imprime la planilla y cárgala dentro de las 48 horas.">
        <a href="{{ route('restaurante.contingencia.planilla') }}" class="btn btn-secundario">Descargar planilla (PDF)</a>
    </x-encabezado>

    @if ($resultados)
        <section class="panel space-y-2" aria-labelledby="resultado-carga">
            <h2 id="resultado-carga" class="text-lg font-extrabold">Resultado de la carga</h2>
            <ul class="divide-y divide-stone-200">
                @foreach ($resultados as $r)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span class="font-semibold">Línea {{ $r['linea'] }} · <span class="font-mono">{{ $r['codigo'] }}</span></span>
                        <span @class(['font-bold', 'text-emerald-800' => $r['aceptada'], 'text-red-800' => ! $r['aceptada']])>{{ $r['mensaje'] }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="panel space-y-4" aria-labelledby="cargar">
        <h2 id="cargar" class="text-lg font-extrabold">Cargar la planilla</h2>
        <p class="text-sm font-semibold text-stone-600">Escribe una fila por cada línea de la planilla. Las filas vacías no cuentan. Cada línea se valida por separado.</p>
        @error('lineas') <p class="font-bold text-red-700">{{ $message }}</p> @enderror

        <form method="POST" action="{{ route('restaurante.contingencia.store') }}" class="space-y-3">
            @csrf
            <div class="hidden grid-cols-[2rem_1fr_1fr_1fr_1fr_1fr] gap-2 text-sm font-extrabold text-stone-600 sm:grid">
                <span>#</span><span>Fecha</span><span>Hora</span><span>Código</span><span>Comida</span><span>Cantidad</span>
            </div>
            @for ($i = 0; $i < $filas; $i++)
                <fieldset class="grid grid-cols-2 gap-2 rounded-2xl border border-stone-200 p-2 sm:grid-cols-[2rem_1fr_1fr_1fr_1fr_1fr] sm:border-0 sm:p-0">
                    <legend class="sr-only">Línea {{ $i + 1 }}</legend>
                    <span class="col-span-2 self-center text-sm font-extrabold text-stone-500 sm:col-span-1">{{ $i + 1 }}</span>
                    <label class="sr-only" for="fecha-{{ $i }}">Fecha de la línea {{ $i + 1 }}</label>
                    <input id="fecha-{{ $i }}" type="date" name="lineas[{{ $i }}][fecha]" value="{{ old("lineas.$i.fecha") }}" max="{{ now()->toDateString() }}" class="campo">
                    <label class="sr-only" for="hora-{{ $i }}">Hora de la línea {{ $i + 1 }}</label>
                    <input id="hora-{{ $i }}" type="time" name="lineas[{{ $i }}][hora]" value="{{ old("lineas.$i.hora") }}" class="campo">
                    <label class="sr-only" for="codigo-{{ $i }}">Código de la línea {{ $i + 1 }}</label>
                    <input id="codigo-{{ $i }}" name="lineas[{{ $i }}][codigo]" value="{{ old("lineas.$i.codigo") }}" maxlength="12" placeholder="Código" autocomplete="off" autocapitalize="characters" class="campo font-mono uppercase">
                    <label class="sr-only" for="tipo-{{ $i }}">Comida de la línea {{ $i + 1 }}</label>
                    <select id="tipo-{{ $i }}" name="lineas[{{ $i }}][tipo]" class="campo">
                        @foreach ($tipos as $tipo)
                            <option value="{{ $tipo }}" @selected(old("lineas.$i.tipo", \App\Models\Producto::DESAYUNO) === $tipo)>{{ \App\Models\Producto::etiquetaTipo($tipo) }}</option>
                        @endforeach
                    </select>
                    <label class="sr-only" for="cantidad-{{ $i }}">Cantidad de la línea {{ $i + 1 }}</label>
                    <input id="cantidad-{{ $i }}" type="number" inputmode="numeric" min="1" max="50" name="lineas[{{ $i }}][cantidad]" value="{{ old("lineas.$i.cantidad") }}" placeholder="Cant." class="campo">
                    @foreach (['fecha', 'hora', 'codigo', 'tipo', 'cantidad'] as $campo)
                        @error("lineas.$i.$campo") <p class="col-span-2 text-sm font-bold text-red-700 sm:col-span-6">Línea {{ $i + 1 }}: {{ $message }}</p> @enderror
                    @endforeach
                </fieldset>
            @endfor
            <button type="submit" class="btn btn-primario min-h-12 w-full">Cargar planilla</button>
        </form>
    </section>

    <section class="space-y-3" aria-labelledby="cargadas">
        <h2 id="cargadas" class="text-lg font-extrabold">Líneas cargadas</h2>
        @if ($cargadas->isEmpty())
            <p class="panel text-stone-600">Todavía no hay líneas cargadas.</p>
        @else
            <table class="tabla">
                <thead><tr><th>Entrega</th><th>Código</th><th>Comidas</th><th>Estado</th></tr></thead>
                <tbody>
                    @foreach ($cargadas as $c)
                        <tr>
                            <td class="tabla-titulo">{{ $c->entregado_en->format('d/m/Y H:i') }}</td>
                            <td data-label="Código"><span class="font-mono">{{ $c->tarjeta->codigo }}</span></td>
                            <td data-label="Comidas"><span>{{ \App\Models\Producto::nombreTipo($c->tipo ?? \App\Models\Producto::DESAYUNO, $c->cantidad) }}</span></td>
                            <td data-label="Estado"><span>{{ $c->nombreEstado() }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $cargadas->links('components.paginacion') }}
        @endif
    </section>

    <section class="space-y-3" aria-labelledby="rechazos">
        <h2 id="rechazos" class="text-lg font-extrabold">Líneas rechazadas</h2>
        @if ($rechazos->isEmpty())
            <p class="panel text-stone-600">Ninguna.</p>
        @else
            <table class="tabla">
                <thead><tr><th>Entrega</th><th>Código</th><th>Cantidad</th><th>Motivo</th></tr></thead>
                <tbody>
                    @foreach ($rechazos as $r)
                        <tr>
                            <td class="tabla-titulo">{{ $r->entregado_en?->format('d/m/Y H:i') }}</td>
                            <td data-label="Código"><span class="font-mono">{{ $r->codigo_leido }}</span></td>
                            <td data-label="Cantidad"><span>{{ $r->cantidad }}</span></td>
                            <td data-label="Motivo"><span>{{ $r->motivo }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $rechazos->links('components.paginacion') }}
        @endif
    </section>
</x-layouts.app>
