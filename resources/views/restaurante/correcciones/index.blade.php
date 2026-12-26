{{-- Corrección de entregas del restaurante (Fase 4.8). Solo el código del ticket: nunca el titular ni la reserva (regla 7e). --}}
<x-layouts.app titulo="Correcciones">
    <x-encabezado titulo="Corregir entregas" subtitulo="Si el cajero marcó una comida de más o la equivocada: anúlala o cámbiala a la comida que el ticket tenía ese día. Dentro de las 48 horas y si el día no está pagado." />

    @error('correccion') <p role="alert" class="rounded-2xl border-2 border-red-600 bg-red-50 p-3 font-bold text-red-900">{{ $message }}</p> @enderror
    @if ($errors->hasAny(['destino', 'motivo']))
        <p role="alert" class="rounded-2xl border-2 border-red-600 bg-red-50 p-3 font-bold text-red-900">{{ $errors->first('destino') ?: $errors->first('motivo') }}</p>
    @endif

    <section class="space-y-3" aria-labelledby="entregas">
        <h2 id="entregas" class="text-lg font-extrabold">Entregas de las últimas 48 horas</h2>
        @if ($entregas->isEmpty())
            <p class="panel text-stone-600">No hay entregas que se puedan corregir.</p>
        @else
            <ul class="space-y-3">
                @foreach ($entregas as $c)
                    <li class="panel space-y-3" data-entrega="{{ $c->id }}">
                        <p class="font-extrabold">
                            {{ $c->entregado_en->format('d/m/Y H:i') }} · <span class="font-mono">{{ $c->linea?->tarjeta?->codigo }}</span>
                            · {{ \App\Models\Producto::etiquetaTipo($c->producto?->tipo ?? \App\Models\Producto::DESAYUNO) }}: {{ $c->producto?->nombre }}
                        </p>
                        <form method="POST" action="{{ route('restaurante.correcciones.store', $c) }}" class="grid gap-2 sm:grid-cols-[1fr_2fr_auto]">
                            @csrf
                            <label class="sr-only" for="destino-{{ $c->id }}">Qué hacer con la entrega {{ $c->id }}</label>
                            <select id="destino-{{ $c->id }}" name="destino" class="campo" required>
                                <option value="{{ \App\Support\Entregas\Correcciones::ANULAR }}">Anular (no se entregó)</option>
                                @foreach ($opciones[$c->id] ?? [] as $tipo => $texto)
                                    <option value="{{ $tipo }}">Cambiar a {{ $texto }}</option>
                                @endforeach
                            </select>
                            <label class="sr-only" for="motivo-{{ $c->id }}">Motivo de la corrección de la entrega {{ $c->id }}</label>
                            <input id="motivo-{{ $c->id }}" name="motivo" minlength="10" maxlength="500" required placeholder="Motivo (obligatorio)" class="campo">
                            <button type="submit" class="btn btn-secundario">Corregir</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            {{ $entregas->links('components.paginacion') }}
        @endif
    </section>

    <section class="space-y-3" aria-labelledby="hechas">
        <h2 id="hechas" class="text-lg font-extrabold">Correcciones hechas</h2>
        @if ($hechas->isEmpty())
            <p class="panel text-stone-600">Ninguna.</p>
        @else
            <table class="tabla">
                <thead><tr><th>Cuándo</th><th>Código</th><th>Corrección</th><th>Motivo</th><th>Por</th></tr></thead>
                <tbody>
                    @foreach ($hechas as $h)
                        <tr>
                            <td class="tabla-titulo">{{ $h->created_at->format('d/m/Y H:i') }}</td>
                            <td data-label="Código"><span class="font-mono">{{ $h->consumo?->linea?->tarjeta?->codigo }}</span></td>
                            <td data-label="Corrección"><span>{{ $h->accion === \App\Models\CorreccionConsumo::ANULAR ? 'Anulada: '.$h->productoAntes?->nombre : $h->productoAntes?->nombre.' → '.$h->productoDespues?->nombre }}</span></td>
                            <td data-label="Motivo"><span>{{ $h->motivo }}</span></td>
                            <td data-label="Por"><span>{{ $h->usuario?->name }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $hechas->links('components.paginacion') }}
        @endif
    </section>
</x-layouts.app>
