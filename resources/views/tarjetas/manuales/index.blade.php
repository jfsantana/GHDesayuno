{{-- Tickets manuales (V0.1 R24 a R28): lista con filtros. El gerente además anula directo, con motivo. --}}
@php use App\Models\Tarjeta; @endphp
<x-layouts.app titulo="Tickets manuales">
    <x-encabezado titulo="Tickets manuales" subtitulo="Cortesía, contingencia y personal interno">
        @if ($puedeCrear)
            <x-boton-nuevo :href="route($ruta.'.manuales.create')">Nuevo ticket</x-boton-nuevo>
        @endif
    </x-encabezado>

    @if (session('imprimir'))
        <p class="panel"><a href="{{ session('imprimir') }}" target="_blank" rel="noopener" class="btn btn-secundario min-h-12 px-4">Imprimir el ticket (80 mm)</a></p>
    @endif

    <form method="GET" action="{{ route($ruta.'.manuales.index') }}" class="panel grid gap-3 sm:grid-cols-4 sm:items-end">
        <div>
            <label for="filtro-tipo" class="etiqueta">Tipo</label>
            <select id="filtro-tipo" name="tipo" class="campo">
                <option value="">Todos</option>
                @foreach (Tarjeta::TIPOS_MANUALES as $tipo)
                    <option value="{{ $tipo }}" @selected(($filtros['tipo'] ?? null) === $tipo)>{{ Tarjeta::TIPOS[$tipo] }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filtro-beneficiario" class="etiqueta">Beneficiario</label>
            <select id="filtro-beneficiario" name="beneficiario" class="campo">
                <option value="">Todos</option>
                @foreach ($beneficiarios as $b)
                    <option value="{{ $b->id }}" @selected((int) ($filtros['beneficiario'] ?? 0) === $b->id)>{{ $b->nombre }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filtro-desde" class="etiqueta">Creados desde</label>
            <input id="filtro-desde" name="desde" type="date" value="{{ $filtros['desde'] ?? '' }}" class="campo">
        </div>
        <div>
            <label for="filtro-hasta" class="etiqueta">Hasta</label>
            <input id="filtro-hasta" name="hasta" type="date" value="{{ $filtros['hasta'] ?? '' }}" class="campo">
        </div>
        <div class="flex gap-2 sm:col-span-4 sm:justify-end">
            <a href="{{ route($ruta.'.manuales.index') }}" class="btn btn-secundario px-4">Limpiar</a>
            <button type="submit" class="btn btn-primario px-6">Filtrar</button>
        </div>
    </form>

    @if ($tickets->isEmpty())
        <x-vacio icono="qr" titulo="No hay tickets manuales con esos filtros">
            <p>Cambia los filtros{{ $puedeCrear ? ' o crea un ticket nuevo' : '' }}.</p>
        </x-vacio>
    @else
        <table class="tabla">
            <thead>
                <tr>
                    <th>Código</th>
                    <th>Tipo</th>
                    <th>Beneficiario</th>
                    <th>Cantidad</th>
                    <th>Vigencia</th>
                    <th>Creado</th>
                    <th>Estado</th>
                    @if ($ruta === 'gerente')
                        <th><span class="sr-only">Acciones</span></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($tickets as $t)
                    <tr>
                        <td class="tabla-titulo font-mono tracking-widest">{{ $t->codigo }}</td>
                        <td data-label="Tipo"><span>{{ $t->nombreTipo() }}{{ $t->habitacion ? ' · hab. '.$t->habitacion : '' }}</span></td>
                        <td data-label="Beneficiario"><span>{{ $t->beneficiario?->nombre }}</span></td>
                        <td data-label="Cantidad"><span>{{ $t->cantidad }} {{ $t->modo_cantidad === Tarjeta::POR_DIA ? 'por día' : 'en total' }} · usados {{ $t->lineas->sum('consumidos') }}</span></td>
                        <td data-label="Vigencia"><span>{{ $t->valido_desde->format('d/m/Y') }} al {{ $t->valido_hasta->format('d/m/Y') }}</span></td>
                        <td data-label="Creado"><span>{{ $t->emitida_en?->format('d/m/Y H:i') }} · {{ $t->emisor?->name }}</span></td>
                        <td data-label="Estado"><span><x-estado :activo="$t->estado === Tarjeta::ACTIVA" :si="$t->nombreEstado()" :no="$t->nombreEstado()" /></span></td>
                        @if ($ruta === 'gerente')
                            <td data-label="Acciones">
                                @if ($t->estaActiva())
                                    <div class="flex flex-col gap-2">
                                        <a href="{{ route('gerente.manuales.imprimir', $t) }}" target="_blank" rel="noopener" class="btn btn-secundario px-3 text-sm">Imprimir</a>
                                        <details>
                                            <summary class="cursor-pointer font-bold text-red-800">Anular</summary>
                                            <form method="POST" action="{{ route('gerente.manuales.anular', $t) }}" class="mt-2 space-y-2">
                                                @csrf
                                                <label for="motivo-{{ $t->id }}" class="etiqueta">Motivo</label>
                                                <textarea id="motivo-{{ $t->id }}" name="motivo" rows="2" minlength="10" maxlength="500" required class="campo"></textarea>
                                                <button type="submit" class="btn btn-peligro min-h-12 w-full" data-confirmar="¿Anular el ticket {{ $t->codigo }}? Ya no entregará más desayunos.">Anular</button>
                                            </form>
                                        </details>
                                    </div>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        {{ $tickets->links('components.paginacion') }}
    @endif
</x-layouts.app>
