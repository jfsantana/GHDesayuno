<x-layouts.app titulo="Tarjetas QR">
    <x-admin.encabezado titulo="Tarjetas QR" :subtitulo="$evento?->nombre" />

    @if (! $evento)
        <x-sin-evento />
    @else
        <ul class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Resumen de tarjetas">
            @foreach ([
                'virgen' => ['Nuevas sin uso', 'Listas para vender', 'border-sky-500'],
                'activa' => ['Activas', 'Con retiros pendientes', 'border-amber-500'],
                'completada' => ['Completadas', 'Todo retirado', 'border-emerald-600'],
                'anulada' => ['Anuladas', 'Sin uso', 'border-stone-400'],
            ] as $estado => [$titulo, $detalle, $borde])
                <li class="panel border-t-4! p-4! {{ $borde }}" data-estado="{{ $estado }}">
                    <p class="text-4xl font-extrabold">{{ $conteo[$estado] }}</p>
                    <p class="font-extrabold">{{ $titulo }}</p>
                    <p class="text-sm font-semibold text-stone-600">{{ $detalle }}</p>
                </li>
            @endforeach
        </ul>

        <section class="panel space-y-4">
            <div>
                <h2 class="text-xl font-extrabold">Generar un lote</h2>
                <p class="font-semibold text-stone-600">Se crean tarjetas nuevas sin uso, cada una con su código, para este evento.</p>
            </div>

            <form method="POST" action="{{ route('admin.tarjetas.generar') }}" class="grid grid-cols-3 gap-2" data-una-vez>
                @csrf
                @foreach ([50, 100, 200] as $cantidad)
                    <button type="submit" name="cantidad" value="{{ $cantidad }}" class="btn btn-primario min-h-16 flex-col gap-0 px-2"
                            data-confirmar="¿Generar {{ $cantidad }} tarjetas nuevas?">
                        <span class="text-2xl leading-none">{{ $cantidad }}</span>
                        <span class="text-xs">tarjetas</span>
                    </button>
                @endforeach
            </form>

            <form method="POST" action="{{ route('admin.tarjetas.generar') }}" data-una-vez data-confirmar="¿Generar las tarjetas indicadas?">
                @csrf
                <x-campo nombre="cantidad" etiqueta="Otra cantidad" :ayuda="'Entre 1 y '.\App\Support\LoteTarjetas::MAXIMO.' por lote. Cada hoja Carta lleva '.\App\Http\Controllers\Admin\TarjetaController::POR_HOJA.'.'">
                    <div class="flex gap-2">
                        <input id="cantidad" name="cantidad" type="number" inputmode="numeric" min="1" max="{{ \App\Support\LoteTarjetas::MAXIMO }}"
                               value="{{ old('cantidad') }}" placeholder="Ej. 36" class="campo min-w-0 flex-1" required
                               @error('cantidad') aria-invalid="true" @enderror>
                        <button type="submit" class="btn btn-secundario min-h-14">Generar</button>
                    </div>
                </x-campo>
            </form>
        </section>

        <section class="panel space-y-4">
            <h2 class="text-xl font-extrabold">Imprimir</h2>

            @if (! $conteo['virgen'])
                <p class="font-semibold text-stone-600">No hay tarjetas nuevas sin uso. Genera un lote para imprimirlas.</p>
            @else
                <form method="GET" action="{{ route('admin.tarjetas.imprimir') }}" class="space-y-3">
                    <fieldset class="grid gap-2 sm:grid-cols-2">
                        <legend class="sr-only">Qué tarjetas imprimir</legend>

                        @foreach ([
                            'ultimo' => ['Último lote', $virgenesUltimoLote, 'Generado '.$ultimoLote?->diffForHumans()],
                            'todas' => ['Todas las nuevas sin uso', $conteo['virgen'], 'Incluye lotes anteriores'],
                        ] as $valor => [$titulo, $cantidad, $detalle])
                            <label @class(['flex min-h-16 items-center gap-3 rounded-xl border-2 border-stone-300 px-4 py-2 has-checked:border-stone-900 has-checked:bg-amber-50', 'cursor-pointer' => $cantidad, 'opacity-60' => ! $cantidad])>
                                <input type="radio" name="lote" value="{{ $valor }}" class="size-6 shrink-0 accent-marca"
                                       @checked($valor === ($virgenesUltimoLote ? 'ultimo' : 'todas')) @disabled(! $cantidad)>
                                <span>
                                    <span class="block font-extrabold">{{ $titulo }} ({{ $cantidad }})</span>
                                    <span class="block text-sm font-semibold text-stone-600">{{ $detalle }}</span>
                                </span>
                            </label>
                        @endforeach
                    </fieldset>

                    <button type="submit" class="btn btn-primario min-h-14 w-full px-3 text-center text-lg leading-tight">
                        <x-icono nombre="qr" class="hidden size-6 sm:block" />
                        Imprimir Tarjetas Nuevas sin uso
                    </button>
                </form>
            @endif
        </section>
    @endif
</x-layouts.app>
