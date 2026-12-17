{{-- Desayunos por habitación (V0.1 Fase 4.2): lo calculado desde el ICG, para compararlo. Sin nombres ni contacto. --}}
<x-layouts.app titulo="Desayunos por habitación">
    <x-encabezado titulo="Desayunos por habitación" subtitulo="Calculados desde el ICG. Se actualizan solos; aquí puedes consultarlos y releer una reserva." />

    <form method="GET" class="flex flex-wrap items-end gap-2">
        <div>
            <label for="por" class="etiqueta">Buscar por</label>
            <select id="por" name="por" class="campo">
                <option value="reserva" @selected($por === 'reserva')>Número de reserva</option>
                <option value="habitacion" @selected($por === 'habitacion')>Número de habitación</option>
            </select>
        </div>
        <div>
            <label for="numero" class="etiqueta">Número</label>
            <input id="numero" name="numero" value="{{ $numero }}" inputmode="numeric" autocomplete="off" class="campo" required>
        </div>
        <button type="submit" class="btn btn-primario px-4">Buscar</button>
    </form>

    @if ($reservas !== null && $reservas->isEmpty())
        <section class="panel flex flex-wrap items-center justify-between gap-3">
            <p class="font-semibold text-stone-700">
                @if ($por === 'reserva')
                    La reserva {{ $numero }} todavía no está leída.
                @else
                    No hay reservas activas con la habitación {{ $numero }}.
                @endif
            </p>
            @if ($por === 'reserva')
                <form method="POST" action="{{ route('admin.desayunos.releer') }}">
                    @csrf
                    <input type="hidden" name="numero" value="{{ $numero }}">
                    <button type="submit" class="btn btn-secundario px-4">Leer del ICG</button>
                </form>
            @endif
        </section>
    @endif

    @foreach ($reservas ?? [] as $reserva)
        <section class="panel space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-xl font-extrabold">Reserva {{ $reserva->num_reserva }}</h2>
                    <p class="font-semibold text-stone-600">
                        Del {{ $reserva->check_in->format('d/m/Y') }} al {{ $reserva->check_out->format('d/m/Y') }}
                        · {{ \App\Support\Icg\ReservaIcg::ESTADOS[$reserva->estado_icg] ?? 'Estado '.$reserva->estado_icg }}
                        · Leída {{ $reserva->derechos_leidos_en?->format('d/m/Y H:i') ?? 'nunca' }}
                    </p>
                    @if ($reserva->pendiente_icg)
                        <p class="mt-1 font-bold text-amber-800">Pendiente de releer ({{ $reserva->intentos_icg }} intento(s)): {{ $reserva->error_icg }}</p>
                    @endif
                </div>
                <form method="POST" action="{{ route('admin.desayunos.releer') }}">
                    @csrf
                    <input type="hidden" name="numero" value="{{ $reserva->num_reserva }}">
                    <button type="submit" class="btn btn-secundario px-4">Releer del ICG</button>
                </form>
            </div>

            @forelse ($reserva->habitacionesIcg as $hab)
                @php
                    $noches = $hab->derechos->where('origen', \App\Models\Derecho::REGIMEN)->sortBy('noche');
                    $adicionales = $hab->derechos->where('origen', \App\Models\Derecho::ADICIONAL)->sortBy('cargado_el');
                @endphp
                <div class="space-y-3 rounded-2xl border-2 border-stone-200 p-4">
                    <h3 class="text-lg font-extrabold">
                        Habitación {{ $hab->habitacion ?: 'sin asignar' }}
                        <span class="font-semibold text-stone-600">· línea {{ $hab->linea }} · {{ $hab->nombreEstado() }} · del {{ $hab->entrada->format('d/m') }} al {{ $hab->salida->format('d/m/Y') }}</span>
                    </h3>

                    @if ($hab->derechos->isEmpty())
                        <p class="font-semibold text-stone-600">Sin desayunos: la habitación o la reserva está anulada, en no show o sin noches.</p>
                    @else
                        <table class="tabla">
                            <thead><tr><th>Día</th><th>Del régimen</th><th>Adicionales disponibles</th><th>Total</th></tr></thead>
                            <tbody>
                                @foreach ($hab->dias() as $d)
                                    <tr>
                                        <td class="tabla-titulo">{{ $d['dia']->translatedFormat('D d/m') }}</td>
                                        <td data-label="Del régimen"><span class="tabular-nums">{{ $d['regimen'] }}</span></td>
                                        <td data-label="Adicionales disponibles"><span class="tabular-nums">{{ $d['adicionales'] }}</span></td>
                                        <td data-label="Total"><span class="tabular-nums font-extrabold">{{ $d['total'] }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <p class="text-sm font-semibold text-stone-600">Los adicionales no se pierden: valen desde el día del cargo hasta la salida. Todavía no se descuenta lo ya entregado.</p>

                        <details>
                            <summary class="cursor-pointer font-bold">Noches ({{ $noches->count() }}) y adicionales ({{ $adicionales->count() }}) leídos del ICG</summary>
                            <table class="tabla mt-2">
                                <thead><tr><th>Noche</th><th>Régimen</th><th>Adultos</th><th>Niños</th><th>Bebés</th><th>Desayunos al día siguiente</th></tr></thead>
                                <tbody>
                                    @foreach ($noches as $n)
                                        <tr>
                                            <td class="tabla-titulo">{{ $n->noche->format('d/m/Y') }}</td>
                                            <td data-label="Régimen"><span>{{ $n->regimen ?? '—' }}</span></td>
                                            <td data-label="Adultos"><span class="tabular-nums">{{ $n->adultos }}</span></td>
                                            <td data-label="Niños"><span class="tabular-nums">{{ $n->ninos }}</span></td>
                                            <td data-label="Bebés"><span class="tabular-nums">{{ $n->bebes }}</span></td>
                                            <td data-label="Desayunos al día siguiente"><span class="tabular-nums">{{ $n->cantidad }}</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @if ($adicionales->isNotEmpty())
                                <table class="tabla mt-2">
                                    <thead><tr><th>Cargado el</th><th>Artículo</th><th>Unidades</th><th>Valen</th></tr></thead>
                                    <tbody>
                                        @foreach ($adicionales as $a)
                                            <tr>
                                                <td class="tabla-titulo">{{ $a->cargado_el->format('d/m/Y') }}</td>
                                                <td data-label="Artículo"><span>{{ $a->articulo_icg }} {{ $a->descripcion }}</span></td>
                                                <td data-label="Unidades"><span class="tabular-nums">{{ $a->cantidad }}</span></td>
                                                <td data-label="Valen"><span>del {{ $a->desde->format('d/m') }} al {{ $a->hasta->format('d/m/Y') }}</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                        </details>
                    @endif
                </div>
            @empty
                <p class="font-semibold text-stone-600">La reserva no tiene habitaciones en el ICG.</p>
            @endforelse
        </section>
    @endforeach

    @if ($reservas !== null && $reservas->hasPages())
        {{ $reservas->links('components.paginacion') }}
    @endif
</x-layouts.app>
