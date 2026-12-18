{{-- Página del huésped (SPEC §3.2): solo consulta. Sin nombre, reserva, teléfono ni correo. --}}
<x-layouts.guest titulo="Mi ticket de comidas">
    @if (! $tarjeta)
        <section class="panel text-center font-bold">No encontramos esta tarjeta. Revisa el enlace o pregunta en recepción.</section>
    @else
        @php
            $nombres = [
                \App\Models\Tarjeta::ACTIVA => 'Activa', \App\Models\Tarjeta::ANULACION_SOLICITADA => 'Activa',
                \App\Models\Tarjeta::VENCIDA => 'Terminada', \App\Models\Tarjeta::ANULADA => 'Anulada', \App\Models\Tarjeta::CONSUMIDA => 'Terminada', \App\Models\Tarjeta::CONCILIADA => 'Terminada',
            ];
        @endphp

        <section class="panel space-y-3 text-center">
            <p class="font-mono text-3xl font-extrabold tracking-widest">{{ $tarjeta->codigo }}</p>
            @if ($tarjeta->habitacion)
                <p class="text-lg font-extrabold">Habitación {{ $tarjeta->habitacion }}</p>
            @endif
            <x-estado :activo="$tarjeta->estaActiva()" :si="$nombres[$tarjeta->estado]" :no="$nombres[$tarjeta->estado]" />
            <p class="font-semibold text-stone-700">Del {{ $tarjeta->valido_desde->format('d/m/Y') }} al {{ $tarjeta->valido_hasta->format('d/m/Y') }}</p>
            @if ($hotel)
                @foreach (array_keys($estados) as $tipo)
                    @if ($hotel->textoHorario($tipo))
                        <p class="font-semibold text-stone-700">{{ \App\Models\Producto::etiquetaTipo($tipo) }} {{ $hotel->textoHorario($tipo) }}</p>
                    @endif
                @endforeach
            @endif
        </section>

        @if ($tarjeta->estaActiva())
            <section class="panel space-y-2" aria-labelledby="hoy">
                <h2 id="hoy" class="text-lg font-extrabold">Hoy</h2>
                {{-- Fase 4.8: un bloque por comida del ticket. --}}
                @foreach ($estados as $tipo => $e)
                    @if (count($estados) > 1)
                        <h3 class="pt-2 font-extrabold">{{ \App\Models\Producto::etiquetaTipo($tipo) }}</h3>
                    @endif
                    <dl class="grid grid-cols-3 gap-2 text-center">
                        <div><dt class="text-sm font-bold text-stone-600">Le corresponden</dt><dd class="text-3xl font-extrabold">{{ $e->hoy }}</dd></div>
                        <div><dt class="text-sm font-bold text-stone-600">Entregados</dt><dd class="text-3xl font-extrabold">{{ $e->entregadosHoy }}</dd></div>
                        <div><dt class="text-sm font-bold text-stone-600">Pendientes</dt><dd class="text-3xl font-extrabold text-emerald-800">{{ $e->pendientesHoy }}</dd></div>
                    </dl>
                    @if ($e->hoyCerrado)
                        <p class="text-center font-semibold text-amber-800">{{ ucfirst(\App\Models\TipoComida::de($tipo)?->femenino ? 'la '.\App\Models\Producto::singular($tipo) : 'el '.\App\Models\Producto::singular($tipo)) }} de hoy ya cerró ({{ $hotel?->cierreDe($tipo) }}).</p>
                    @endif
                    @if ($e->adicionalesHoy > 0 && ! $tarjeta->esManual())
                        <p class="text-center font-semibold text-stone-700">Incluye {{ \App\Models\Producto::nombreTipo($tipo, $e->adicionalesHoy) }} {{ $e->adicionalesHoy === 1 ? 'adicional' : 'adicionales' }}, para usar hasta la salida.</p>
                    @endif
                @endforeach
            </section>
        @endif

        <section class="panel space-y-2" aria-labelledby="estadia">
            <h2 id="estadia" class="text-lg font-extrabold">{{ $tarjeta->esManual() ? 'En toda la vigencia' : 'En su estadía' }}</h2>
            <dl class="grid grid-cols-2 gap-2 text-center">
                <div><dt class="text-sm font-bold text-stone-600">Entregados</dt><dd class="text-3xl font-extrabold">{{ $estado->entregadosEstadia }}</dd></div>
                <div><dt class="text-sm font-bold text-stone-600">Pendientes</dt><dd class="text-3xl font-extrabold">{{ $estado->pendientesEstadia }}</dd></div>
            </dl>
            @if ($tarjeta->esManual())
                <p class="text-center text-sm font-semibold text-stone-600">{{ $tarjeta->modo_cantidad === \App\Models\Tarjeta::TOTAL ? 'Puede usarlos cualquier día de la vigencia.' : 'Lo no tomado en el día no se acumula.' }}</p>
            @else
                <p class="text-center text-sm font-semibold text-stone-600">{{ array_keys($estados) === [\App\Models\Producto::DESAYUNO] ? 'El desayuno incluido' : 'Lo incluido' }} no tomado en su día no se acumula; los adicionales sí, hasta la salida.</p>
            @endif
        </section>

        @if ($tarjeta->estaActiva() && $dias !== [])
            <section class="panel space-y-2" aria-labelledby="dias">
                <h2 id="dias" class="text-lg font-extrabold">{{ array_keys($estados) === [\App\Models\Producto::DESAYUNO] ? 'Desayunos por día' : 'Comidas por día' }}</h2>
                <ul class="divide-y divide-stone-200">
                    @foreach ($dias as $d)
                        <li class="flex justify-between py-1 font-semibold">
                            <span>{{ $d['dia']->translatedFormat('D d/m') }}</span>
                            @if (array_keys($estados) === [\App\Models\Producto::DESAYUNO])
                                <span class="tabular-nums">{{ $d['regimen'] }}@if ($d['adicionales'] > 0) <span class="text-stone-600">+ {{ $d['adicionales'] }} adic.</span>@endif</span>
                            @else
                                <span class="tabular-nums">{{ collect($d['tipos'])->map(fn ($n, $t) => \App\Models\Producto::nombreTipo($t, $n['regimen'] + $n['adicionales']))->implode(' · ') ?: '—' }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endif
</x-layouts.guest>
