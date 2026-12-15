{{-- Ajustes de cuadre (SPEC §7b): solo el gerente del hotel. --}}
<x-layouts.app titulo="Ajustes de cuadre">
    <x-encabezado titulo="Ajustes de cuadre" :subtitulo="'Corrigen un periodo cerrado sin tocarlo: el ajuste cae en el periodo en curso ('.$actual->codigo.').'" />

    <form method="POST" action="{{ route('gerente.ajustes.store') }}" class="panel space-y-4">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <x-campo nombre="periodo_ajustado_id" etiqueta="Periodo cerrado que se corrige">
                <select id="periodo_ajustado_id" name="periodo_ajustado_id" class="campo" required>
                    <option value="">Elige…</option>
                    @foreach ($cerrados as $p)
                        <option value="{{ $p->id }}" @selected((string) old('periodo_ajustado_id') === (string) $p->id)>{{ $p->codigo }}</option>
                    @endforeach
                </select>
            </x-campo>
            <x-campo nombre="restaurante_id" etiqueta="Restaurante">
                <select id="restaurante_id" name="restaurante_id" class="campo" required>
                    <option value="">Elige…</option>
                    @foreach ($restaurantes as $r)
                        <option value="{{ $r->id }}" @selected((string) old('restaurante_id') === (string) $r->id)>{{ $r->nombre }}</option>
                    @endforeach
                </select>
            </x-campo>
            <x-entrada nombre="monto_usd" etiqueta="Monto a cuadrar en USD" inputmode="decimal" required ayuda="Positivo suma al restaurante; negativo resta. El equivalente en Bs se calcula con la tasa de hoy." />
            <x-entrada nombre="motivo" etiqueta="Motivo" required maxlength="500" />
        </div>
        @if ($cerrados->isEmpty())
            <p class="font-bold text-stone-600">Todavía no hay periodos cerrados para ajustar.</p>
        @endif
        <button type="submit" class="btn btn-primario min-h-12 w-full" @disabled($cerrados->isEmpty())>Registrar ajuste</button>
    </form>

    <section class="space-y-3" aria-labelledby="registrados">
        <h2 id="registrados" class="text-lg font-extrabold">Ajustes registrados</h2>
        @if ($ajustes->isEmpty())
            <p class="panel text-stone-600">Ninguno.</p>
        @else
            <table class="tabla">
                <thead><tr><th>Artículo</th><th>Restaurante</th><th>USD</th><th>Bs</th><th>En el periodo</th><th>Motivo</th></tr></thead>
                <tbody>
                    @foreach ($ajustes as $a)
                        <tr>
                            <td class="tabla-titulo">Ajuste {{ $a->periodoAjustado->codigo }}</td>
                            <td data-label="Restaurante"><span>{{ $a->restaurante->nombre }}</span></td>
                            <td data-label="USD"><span>{{ \App\Support\Reportes\Reporte::dinero($a->monto_usd) }}</span></td>
                            <td data-label="Bs"><span>{{ \App\Support\Reportes\Reporte::dinero($a->monto_bs) }}</span></td>
                            <td data-label="En el periodo"><span>{{ $a->periodo->codigo }}</span></td>
                            <td data-label="Motivo"><span>{{ $a->motivo }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $ajustes->links('components.paginacion') }}
        @endif
    </section>
</x-layouts.app>
