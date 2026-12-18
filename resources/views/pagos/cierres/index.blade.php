{{-- Cierres de pago (V0.1 R34 a R39): financiero (lista), gerente (revierte) y restaurante (sus cierres vigentes). --}}
@php
    use App\Models\CierrePago;
    $d = fn ($v) => \App\Support\Dinero::formato($v);
@endphp
<x-layouts.app :titulo="$propio ? 'Cierres pagados' : 'Cierres de pago'">
    <x-encabezado :titulo="$propio ? 'Cierres pagados' : 'Cierres de pago'"
                  :subtitulo="$propio ? $propio->nombre.' · descarga el reporte de cada cierre' : 'Por restaurante y días, en USD, con la tasa acordada'">
        @if ($ruta === 'financiero')
            <x-boton-nuevo :href="route('financiero.cierres.create')">Nuevo cierre</x-boton-nuevo>
        @endif
    </x-encabezado>

    @unless ($propio)
        <form method="GET" action="{{ route($ruta.'.cierres.index') }}" class="panel grid gap-3 sm:grid-cols-3 sm:items-end">
            <div>
                <label for="filtro-restaurante" class="etiqueta">Restaurante</label>
                <select id="filtro-restaurante" name="restaurante" class="campo">
                    <option value="">Todos</option>
                    @foreach ($restaurantes as $r)
                        <option value="{{ $r->id }}" @selected((int) ($filtros['restaurante'] ?? 0) === $r->id)>{{ $r->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filtro-estado" class="etiqueta">Estado</label>
                <select id="filtro-estado" name="estado" class="campo">
                    <option value="">Todos</option>
                    <option value="{{ CierrePago::VIGENTE }}" @selected(($filtros['estado'] ?? null) === CierrePago::VIGENTE)>Pagados</option>
                    <option value="{{ CierrePago::REVERTIDO }}" @selected(($filtros['estado'] ?? null) === CierrePago::REVERTIDO)>Revertidos</option>
                </select>
            </div>
            <div class="flex gap-2 sm:justify-end">
                <a href="{{ route($ruta.'.cierres.index') }}" class="btn btn-secundario px-4">Limpiar</a>
                <button type="submit" class="btn btn-primario px-6">Filtrar</button>
            </div>
        </form>
    @endunless

    @if ($cierres->isEmpty())
        <x-vacio icono="evento" titulo="No hay cierres">
            <p>{{ $ruta === 'financiero' ? 'Crea el primero con «Nuevo cierre».' : 'Cuando el financiero cierre un pago, aparecerá aquí.' }}</p>
        </x-vacio>
    @else
        <table class="tabla">
            <thead>
                <tr><th>N.º</th>@unless ($propio)<th>Restaurante</th>@endunless<th>Días</th><th>Desayunos</th><th>Total USD</th><th>Tasa · Bs</th><th>Cerrado</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr>
            </thead>
            <tbody>
                @foreach ($cierres as $c)
                    <tr>
                        <td class="tabla-titulo">{{ $c->id }}</td>
                        @unless ($propio)<td data-label="Restaurante"><span>{{ $c->restaurante->nombre }}</span></td>@endunless
                        <td data-label="Días"><span>{{ $c->dias() }}</span></td>
                        <td data-label="Desayunos"><span>{{ $c->desayunos }}</span></td>
                        <td data-label="Total USD"><span>{{ $d($c->total_usd) }}</span></td>
                        <td data-label="Tasa · Bs"><span>{{ number_format((float) $c->tasa_acordada, 4, ',', '.') }} · {{ $d($c->total_bs) }}</span></td>
                        <td data-label="Cerrado"><span>{{ $c->cerrado_en->format('d/m/Y H:i') }} · {{ $c->cerrador?->name }}</span></td>
                        <td data-label="Estado">
                            <span>
                                <x-estado :activo="$c->vigente()" si="Pagado" no="Revertido" />
                                @unless ($c->vigente())
                                    <span class="block text-sm font-semibold text-stone-600">{{ $c->revertido_en?->format('d/m/Y H:i') }} · {{ $c->revertidor?->name }}: {{ $c->motivo_reverso }}</span>
                                @endunless
                                @unless ($c->integro())
                                    <span class="block text-sm font-bold text-red-800">El PDF guardado no coincide con su huella.</span>
                                @endunless
                            </span>
                        </td>
                        <td data-label="Acciones">
                            <div class="flex flex-col gap-2">
                                <a href="{{ route($ruta.'.cierres.descargar', $c) }}" class="btn btn-secundario px-3 text-sm">Descargar PDF</a>
                                @if ($ruta === 'gerente' && $c->vigente())
                                    <details>
                                        <summary class="cursor-pointer font-bold text-red-800">Revertir</summary>
                                        <form method="POST" action="{{ route('gerente.cierres.revertir', $c) }}" class="mt-2 space-y-2">
                                            @csrf
                                            <label for="motivo-{{ $c->id }}" class="etiqueta">Motivo</label>
                                            <textarea id="motivo-{{ $c->id }}" name="motivo" rows="2" minlength="10" maxlength="500" required class="campo"></textarea>
                                            <button type="submit" class="btn btn-peligro min-h-12 w-full" data-confirmar="¿Revertir el cierre N.º {{ $c->id }}? Los días vuelven a quedar abiertos y se envían correos de corrección.">Revertir</button>
                                        </form>
                                    </details>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        {{ $cierres->links('components.paginacion') }}
    @endif
</x-layouts.app>
