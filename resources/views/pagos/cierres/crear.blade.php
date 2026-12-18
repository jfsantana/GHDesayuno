{{-- Nuevo cierre de pago (V0.1 R34): restaurante y días, el detalle por día y la tasa acordada. --}}
@php $d = fn ($v) => \App\Support\Dinero::formato($v); @endphp
<x-layouts.app titulo="Nuevo cierre de pago">
    <x-encabezado titulo="Nuevo cierre de pago" subtitulo="Elige el restaurante y los días; revisa el detalle y escribe la tasa acordada" />

    @error('cierre')
        <p role="alert" class="rounded-2xl border-2 border-red-600 bg-red-50 p-4 font-bold text-red-900">{{ $message }}</p>
    @enderror

    <form method="GET" action="{{ route('financiero.cierres.create') }}" class="panel grid gap-3 sm:grid-cols-4 sm:items-end">
        <div class="sm:col-span-2">
            <label for="restaurante" class="etiqueta">Restaurante</label>
            <select id="restaurante" name="restaurante" class="campo" required>
                <option value="">Elige…</option>
                @foreach ($restaurantes as $r)
                    <option value="{{ $r->id }}" @selected((int) ($datos['restaurante'] ?? 0) === $r->id)>{{ $r->nombre }}{{ $r->activo ? '' : ' (inactivo)' }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="desde" class="etiqueta">Desde</label>
            <input id="desde" name="desde" type="date" value="{{ $datos['desde'] }}" max="{{ now()->subDay()->toDateString() }}" class="campo" required>
        </div>
        <div>
            <label for="hasta" class="etiqueta">Hasta (incluido)</label>
            <input id="hasta" name="hasta" type="date" value="{{ $datos['hasta'] }}" max="{{ now()->subDay()->toDateString() }}" class="campo" required>
        </div>
        <div class="flex justify-end sm:col-span-4">
            <button type="submit" class="btn btn-primario px-6">Ver los días</button>
        </div>
    </form>

    @if ($resumen)
        <section class="space-y-3" aria-labelledby="detalle">
            <h2 id="detalle" class="text-lg font-extrabold">{{ $restaurante->nombre }} · del {{ \Illuminate\Support\Carbon::parse($datos['desde'])->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($datos['hasta'])->format('d/m/Y') }}</h2>

            @if ($resumen['solapes']->isNotEmpty())
                <p role="alert" class="rounded-2xl border-2 border-red-600 bg-red-50 p-3 font-bold text-red-900">Ya pagado: {{ $resumen['solapes']->map->dias()->implode(', ') }}. Elige otros días.</p>
            @endif
            @if ($resumen['pendientes'] > 0)
                <p role="alert" class="rounded-2xl border-2 border-amber-500 bg-amber-100 p-3 font-bold text-amber-950">Hay {{ $resumen['pendientes'] }} contingencia(s) por aprobar en esos días: el administrador debe decidirlas antes de cerrar.</p>
            @endif

            <div class="overflow-x-auto rounded-2xl border border-stone-200 bg-white">
                <table class="reporte">
                    <thead><tr><th>Día</th><th class="n">Desayunos</th><th class="n">Costo USD</th></tr></thead>
                    <tbody>
                        @forelse ($resumen['dias'] as $dia)
                            <tr><td>{{ \Illuminate\Support\Carbon::parse($dia->dia)->translatedFormat('D d/m/Y') }}</td><td class="n">{{ $dia->desayunos }}</td><td class="n">{{ $d($dia->costo_usd) }}</td></tr>
                        @empty
                            <tr><td colspan="3">Sin desayunos por pagar en esos días.</td></tr>
                        @endforelse
                        <tr class="total"><td>Desayunos</td><td class="n">{{ $resumen['desayunos'] }}</td><td class="n">{{ $d($resumen['consumos_usd']) }}</td></tr>
                        <tr><td>Ajustes ({{ $resumen['ajustes']->count() }})</td><td></td><td class="n">{{ $d($resumen['ajustes_usd']) }}</td></tr>
                        <tr class="total"><td>Total a pagar</td><td></td><td class="n">USD {{ $d($resumen['total_usd']) }}</td></tr>
                    </tbody>
                </table>
            </div>

            <form method="POST" action="{{ route('financiero.cierres.store') }}" class="panel max-w-2xl space-y-4" data-una-vez>
                @csrf
                <input type="hidden" name="restaurante" value="{{ $restaurante->id }}">
                <input type="hidden" name="desde" value="{{ $datos['desde'] }}">
                <input type="hidden" name="hasta" value="{{ $datos['hasta'] }}">
                <x-entrada nombre="tasa" etiqueta="Tasa acordada (Bs por USD)" inputmode="decimal" maxlength="20" required
                           :ayuda="$referencia ? 'Referencia del ICG del '.\Illuminate\Support\Carbon::parse($datos['hasta'])->format('d/m/Y').': '.number_format((float) $referencia, 4, ',', '.') : 'El ICG no dio la cotización de referencia: escribe la tasa acordada.'" />
                <x-interruptor nombre="avisar_restaurante" etiqueta="Enviar también el correo al restaurante" :ayuda="$restaurante->email ? 'Se envía a '.$restaurante->email : 'El restaurante no tiene correo en su ficha.'" />
                <p class="text-sm font-semibold text-stone-600">Al cerrar, estos días quedan pagados: no admiten contingencias ni ajustes. Solo el gerente puede revertirlo.</p>
                <x-acciones-formulario :cancelar="route('financiero.cierres.index')" texto="Cerrar y pagar" />
            </form>
        </section>
    @endif
</x-layouts.app>
