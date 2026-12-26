{{-- Nuevo ticket manual (V0.1 R24 a R27): cortesía, contingencia o personal interno, según el rol. --}}
@php
    use App\Models\Beneficiario;
    use App\Models\Tarjeta;
    $tipoElegido = old('tipo', $tipos[0]);
    $trabajadores = $beneficiarios->where('tipo', Beneficiario::TRABAJADOR);
    $externos = $beneficiarios->where('tipo', Beneficiario::EXTERNO);
    $canales = old('canales', []);
@endphp
<x-layouts.app titulo="Nuevo ticket manual">
    <x-encabezado titulo="Nuevo ticket manual" subtitulo="Para quien no tiene ticket de habitación. Se paga igual que un desayuno normal y sale aparte en los tableros." />

    @error('ticket')
        <p role="alert" class="rounded-2xl border-2 border-red-600 bg-red-50 p-4 font-bold text-red-900">{{ $message }}</p>
    @enderror

    <form method="POST" action="{{ route($ruta.'.manuales.store') }}" class="panel max-w-3xl space-y-6" data-una-vez>
        @csrf

        <fieldset class="space-y-2">
            <legend class="etiqueta">Tipo de ticket</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($tipos as $tipo)
                    <label class="flex min-h-14 cursor-pointer items-center gap-3 rounded-xl border-2 border-stone-300 bg-white px-4 py-2 font-bold">
                        <input type="radio" name="tipo" value="{{ $tipo }}" class="size-6 accent-marca" @checked($tipoElegido === $tipo)>
                        {{ Tarjeta::TIPOS[$tipo] }}
                    </label>
                @endforeach
            </div>
            <p class="text-sm font-semibold text-stone-600" data-mostrar-si="tipo=CONTINGENCIA">Solo cuando el ICG no responde y la habitación no tiene su ticket. Cuando el ticket de la habitación aparezca, se concilia.</p>
        </fieldset>

        <fieldset class="space-y-3">
            <legend class="etiqueta">Beneficiario</legend>
            <x-interruptor nombre="nuevo" etiqueta="Es un beneficiario nuevo" ayuda="Se guarda para la próxima vez." />

            <div data-mostrar-si="nuevo=" class="space-y-3">
                <div data-mostrar-si="tipo=INTERNO">
                    <x-campo nombre="beneficiario_id" etiqueta="Trabajador">
                        <select id="beneficiario_id" name="beneficiario_id" class="campo">
                            <option value="">Elige…</option>
                            @foreach ($trabajadores as $b)
                                <option value="{{ $b->id }}" @selected((int) old('beneficiario_id') === $b->id)>{{ $b->nombre }}{{ $b->documento ? ' · '.$b->documento : '' }}</option>
                            @endforeach
                        </select>
                    </x-campo>
                </div>
                <div data-mostrar-si="tipo=CORTESIA|CONTINGENCIA">
                    <x-campo nombre="beneficiario_externo" etiqueta="Beneficiario externo">
                        <select id="beneficiario_externo" name="beneficiario_id" class="campo">
                            <option value="">Elige…</option>
                            @foreach ($externos as $b)
                                <option value="{{ $b->id }}" @selected((int) old('beneficiario_id') === $b->id)>{{ $b->nombre }}{{ $b->documento ? ' · '.$b->documento : '' }}</option>
                            @endforeach
                        </select>
                    </x-campo>
                </div>
            </div>

            <div data-mostrar-si="nuevo=1" class="grid gap-3 rounded-2xl border border-stone-200 p-4 sm:grid-cols-2">
                <x-entrada nombre="b_nombre" etiqueta="Nombre y apellido" maxlength="150" required />
                <x-entrada nombre="b_documento" etiqueta="Documento" maxlength="30" ayuda="Opcional." />
                <p class="text-sm font-semibold text-stone-600 sm:self-end">El correo y el teléfono van en «Cómo se entrega» y quedan guardados en su ficha.</p>
            </div>
        </fieldset>

        <fieldset class="space-y-3">
            <legend class="etiqueta">Qué comida y cuántas</legend>
            @if ($comidas->count() > 1)
                <x-campo nombre="producto_id" etiqueta="Comida">
                    <select id="producto_id" name="producto_id" class="campo" @error('producto_id') aria-invalid="true" @enderror>
                        @foreach ($comidas as $c)
                            <option value="{{ $c->id }}" @selected((string) old('producto_id', $comidas->first()->id) === (string) $c->id)>{{ $c->nombre }} ({{ \App\Models\Producto::etiquetaTipo($c->tipo) }})</option>
                        @endforeach
                    </select>
                </x-campo>
            @endif
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ([Tarjeta::POR_DIA => 'Por día (lo no tomado en el día no se acumula)', Tarjeta::TOTAL => 'En total (se usan cualquier día de la vigencia)'] as $valor => $texto)
                    <label class="flex min-h-14 cursor-pointer items-center gap-3 rounded-xl border-2 border-stone-300 bg-white px-4 py-2 font-bold">
                        <input type="radio" name="modo_cantidad" value="{{ $valor }}" class="size-6 accent-marca" @checked(old('modo_cantidad', Tarjeta::POR_DIA) === $valor)>
                        {{ $texto }}
                    </label>
                @endforeach
            </div>
            <div class="grid gap-3 sm:grid-cols-3">
                <x-entrada nombre="cantidad" etiqueta="Cantidad" type="number" min="1" max="999" inputmode="numeric" :valor="1" required />
                <x-entrada nombre="desde" etiqueta="Desde" type="date" :min="$hoy" :valor="$hoy" required />
                <x-entrada nombre="hasta" etiqueta="Hasta (incluido)" type="date" :min="$hoy" :valor="$hoy" required />
            </div>
        </fieldset>

        <div data-mostrar-si="tipo=CONTINGENCIA" class="grid gap-3 sm:grid-cols-2">
            <x-entrada nombre="habitacion" etiqueta="Habitación" inputmode="numeric" maxlength="5" required />
            <x-entrada nombre="num_reserva" etiqueta="Número de reserva" inputmode="numeric" maxlength="9" ayuda="Opcional, si se conoce." />
        </div>

        <x-campo nombre="observacion" etiqueta="Observación" ayuda="Obligatoria en cortesía y contingencia: explica el porqué del ticket.">
            <textarea id="observacion" name="observacion" rows="3" maxlength="500" class="campo" @error('observacion') aria-invalid="true" @enderror>{{ old('observacion') }}</textarea>
        </x-campo>

        <fieldset class="space-y-3">
            <legend class="etiqueta">Cómo se entrega</legend>
            <div class="grid gap-2 sm:grid-cols-3">
                @foreach (['CORREO' => 'Correo', 'WHATSAPP' => 'WhatsApp', 'IMPRESO' => 'Impreso (80 mm)'] as $valor => $texto)
                    <label class="flex min-h-14 cursor-pointer items-center gap-3 rounded-xl border-2 border-stone-300 bg-white px-4 py-2 font-bold">
                        <input type="checkbox" name="canales[]" value="{{ $valor }}" class="size-6 accent-marca" @checked(in_array($valor, $canales, true))>
                        {{ $texto }}
                    </label>
                @endforeach
            </div>
            @error('canales')<p role="alert" class="font-bold text-red-700">{{ $message }}</p>@enderror
            <div class="grid gap-3 sm:grid-cols-2">
                <x-entrada nombre="correo" etiqueta="Correo" type="email" maxlength="255" autocomplete="off" ayuda="Vacío: se usa el de su ficha." />
                <x-entrada nombre="telefono" etiqueta="Teléfono (WhatsApp)" type="tel" inputmode="tel" maxlength="30" autocomplete="off" ayuda="Con código de país. Vacío: se usa el de su ficha." />
            </div>
            <div data-mostrar-si="nuevo=">
                <x-interruptor nombre="guardar_contacto" etiqueta="Guardar este correo y teléfono en su ficha" />
            </div>
        </fieldset>

        <x-acciones-formulario :cancelar="route($ruta.'.manuales.index')" texto="Crear ticket" />
    </form>
</x-layouts.app>
