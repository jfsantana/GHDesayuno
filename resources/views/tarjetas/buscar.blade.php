{{-- Buscar ticket (V0.1 R15 a R17, R28, R29): por reserva, habitación, código o beneficiario. Recepción y administración. --}}
<x-layouts.app titulo="Buscar ticket">
    <x-encabezado titulo="Buscar ticket" subtitulo="Por número de reserva, de habitación, por código del ticket o por beneficiario de un ticket manual" />

    @if ($porConciliar->isNotEmpty())
        <section class="panel space-y-3 border-2 border-amber-500" aria-labelledby="por-conciliar">
            <h2 id="por-conciliar" class="text-lg font-extrabold text-amber-950">Contingencias por conciliar</h2>
            <p class="font-semibold text-stone-700">La habitación ya tiene su ticket del ICG. Lo entregado con la contingencia se descuenta de la habitación. Si no la concilias, el sistema lo hace solo al terminar el día.</p>
            <ul class="divide-y divide-stone-200">
                @foreach ($porConciliar as $c)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span class="font-semibold">Habitación {{ $c->habitacion }} · contingencia <span class="font-mono">{{ $c->codigo }}</span> → ticket <span class="font-mono">{{ $c->conciliadaCon?->codigo }}</span></span>
                        @if ($ruta === 'recepcion.tarjetas')
                            <form method="POST" action="{{ route('recepcion.tarjetas.conciliar', $c) }}">
                                @csrf
                                <button type="submit" class="btn btn-primario min-h-12 px-4">Conciliar</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
            @error('conciliar')<p role="alert" class="font-bold text-red-800">{{ $message }}</p>@enderror
        </section>
    @endif

    @if (session('imprimir'))
        <p class="panel"><a href="{{ session('imprimir') }}" target="_blank" rel="noopener" class="btn btn-secundario min-h-12 px-4">Imprimir el ticket recién creado (80 mm)</a></p>
    @endif

    <section class="panel">
        <form method="POST" action="{{ route($ruta.'.buscar') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            @csrf
            <x-campo nombre="por" etiqueta="Buscar por">
                <select id="por" name="por" class="campo min-h-14">
                    @foreach (['habitacion' => 'Habitación', 'reserva' => 'Reserva', 'codigo' => 'Código del ticket', 'beneficiario' => 'Beneficiario'] as $valor => $texto)
                        <option value="{{ $valor }}" @selected(old('por', $busqueda['por'] ?? 'habitacion') === $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
            </x-campo>
            <x-campo nombre="termino" etiqueta="Número, código o nombre" class="flex-1">
                <input id="termino" name="termino" maxlength="150" required autocomplete="off"
                       value="{{ old('termino', $busqueda['termino'] ?? '') }}" class="campo text-xl font-bold" @error('termino') aria-invalid="true" @enderror>
            </x-campo>
            <button type="submit" class="btn btn-primario min-h-14 px-6">Buscar</button>
        </form>

        <p class="mt-2 text-sm font-semibold text-stone-600">Ej. 204, 12345, ABC234 o parte del nombre del beneficiario</p>
    </section>

    @if ($tarjetas)
        @if ($sinIcg)
            <p role="alert" class="rounded-2xl border-2 border-amber-500 bg-amber-100 p-3 font-bold text-amber-950">El ICG no respondió: no se pueden mostrar los ocupantes ni corregir su contacto por ahora.</p>
        @endif

        @foreach ($tarjetas as $tarjeta)
            @php($estado = $estados[$tarjeta->id])
            <section class="panel space-y-4" aria-labelledby="tarjeta-{{ $tarjeta->id }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        @if ($tarjeta->esManual())
                            <p class="text-sm font-bold text-stone-600">{{ $tarjeta->nombreTipo() }} · {{ $tarjeta->beneficiario?->nombre }}</p>
                            <h2 id="tarjeta-{{ $tarjeta->id }}" class="text-2xl font-extrabold">
                                {{ $tarjeta->habitacion ? 'Habitación '.$tarjeta->habitacion.' · ' : '' }}<span class="font-mono tracking-widest">{{ $tarjeta->codigo }}</span>
                            </h2>
                            <p class="text-sm font-semibold text-stone-600">
                                Creado el {{ $tarjeta->emitida_en?->format('d/m/Y H:i') }} por {{ $tarjeta->emisor?->name }}
                                · {{ $tarjeta->cantidad }} {{ $tarjeta->modo_cantidad === \App\Models\Tarjeta::POR_DIA ? 'por día' : 'en total' }}
                                · vigente del {{ $tarjeta->valido_desde->format('d/m/Y') }} al {{ $tarjeta->valido_hasta->format('d/m/Y') }}
                            </p>
                            @if ($tarjeta->observacion)
                                <p class="text-sm font-semibold text-stone-700">Observación: {{ $tarjeta->observacion }}</p>
                            @endif
                        @else
                            <p class="text-sm font-bold text-stone-600">Reserva {{ $tarjeta->reserva?->num_reserva }}</p>
                            <h2 id="tarjeta-{{ $tarjeta->id }}" class="text-2xl font-extrabold">
                                {{ $tarjeta->habitacion ? 'Habitación '.$tarjeta->habitacion : 'Sin habitación' }}
                                · <span class="font-mono tracking-widest">{{ $tarjeta->codigo }}</span>
                            </h2>
                            <p class="text-sm font-semibold text-stone-600">
                                Creado el {{ $tarjeta->emitida_en?->format('d/m/Y H:i') }} · {{ $tarjeta->origen === \App\Models\Tarjeta::ICG ? 'automático desde el ICG' : 'V0 (recepción)' }}
                                · vigente del {{ $tarjeta->valido_desde->format('d/m/Y') }} al {{ $tarjeta->valido_hasta->format('d/m/Y') }}
                            </p>
                        @endif
                    </div>
                    <x-estado :activo="$tarjeta->estado === \App\Models\Tarjeta::ACTIVA" :si="$tarjeta->nombreEstado()" :no="$tarjeta->nombreEstado()" />
                </div>

                @if ($tarjeta->estaActiva() && $tarjeta->reserva?->alerta_cancelacion_en && ! $tarjeta->esManual())
                    <p role="alert" class="rounded-2xl border-2 border-amber-500 bg-amber-100 p-3 font-bold text-amber-950">
                        Aviso del ICG del {{ $tarjeta->reserva->alerta_cancelacion_en->format('d/m/Y H:i') }}: la reserva cambió y ya no da desayuno. Revisa la reserva.
                    </p>
                @endif
                @if ($tarjeta->porConciliar())
                    <p role="alert" class="rounded-2xl border-2 border-amber-500 bg-amber-100 p-3 font-bold text-amber-950">
                        Por conciliar: la habitación ya tiene su ticket {{ $tarjeta->conciliadaCon?->codigo }}. Lo entregado con esta contingencia se descuenta de la habitación.
                    </p>
                @elseif ($tarjeta->estado === \App\Models\Tarjeta::CONCILIADA)
                    <p class="font-semibold text-stone-700">Conciliada el {{ $tarjeta->conciliada_en?->format('d/m/Y H:i') }} con el ticket {{ $tarjeta->conciliadaCon?->codigo }}{{ $tarjeta->conciliada_por ? '' : ' (automática, al terminar el día)' }}.</p>
                @elseif (\App\Support\Tarjetas\Conciliacion::habitacionSinDesayunos($tarjeta))
                    <p role="alert" class="rounded-2xl border-2 border-amber-500 bg-amber-100 p-3 font-bold text-amber-950">La habitación no tiene desayunos en el ICG.</p>
                @endif
                @if ($tarjeta->motivo_anulacion)
                    <p class="font-semibold text-stone-700">Motivo de la anulación: {{ $tarjeta->motivo_anulacion }}</p>
                @endif

                <dl class="grid grid-cols-2 gap-2 text-center sm:grid-cols-5">
                    <div><dt class="text-xs font-bold text-stone-600">{{ $tarjeta->modo_cantidad === \App\Models\Tarjeta::TOTAL ? 'Puede usar hoy' : 'Hoy le corresponden' }}</dt><dd class="text-2xl font-extrabold">{{ $estado->hoy }}</dd></div>
                    <div><dt class="text-xs font-bold text-stone-600">Entregados hoy</dt><dd class="text-2xl font-extrabold">{{ $estado->entregadosHoy }}</dd></div>
                    <div><dt class="text-xs font-bold text-stone-600">Pendientes hoy</dt><dd class="text-2xl font-extrabold">{{ $estado->pendientesHoy }}</dd></div>
                    <div><dt class="text-xs font-bold text-stone-600">Entregados en la estadía</dt><dd class="text-2xl font-extrabold">{{ $estado->entregadosEstadia }}</dd></div>
                    <div><dt class="text-xs font-bold text-stone-600">Pendientes en la estadía</dt><dd class="text-2xl font-extrabold">{{ $estado->pendientesEstadia }}</dd></div>
                </dl>
                @if ($estado->hoyCerrado)
                    <p class="text-sm font-semibold text-amber-800">El desayuno de hoy ya cerró.</p>
                @endif

                @php($lista = \App\Http\Controllers\Tarjetas\BuscarTarjetaController::ocupantesDe($ocupantes, $tarjeta))
                @if ($tarjeta->estaActiva() && $lista !== [])
                    <div>
                        <h3 class="font-extrabold">Ocupantes</h3>
                        <ul class="divide-y divide-stone-200">
                            @foreach ($lista as $o)
                                <li class="space-y-2 py-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="font-bold">{{ $o->nombre ?: 'Sin nombre' }} <span class="font-semibold text-stone-600">· {{ $o->adulto ? 'adulto' : 'niño' }}</span></span>
                                        <span class="text-sm font-semibold text-stone-700">
                                            {{ \App\Support\Icg\ContactoIcg::correoValido($o->correo) ? \App\Support\Enmascarar::correo($o->correo) : 'sin correo válido' }}
                                            · {{ \App\Support\Icg\ContactoIcg::telefonoValido($o->telefono) ? \App\Support\Enmascarar::telefono($o->telefono) : 'sin teléfono válido' }}
                                        </span>
                                    </div>
                                    @if ($tarjeta->estado === \App\Models\Tarjeta::ACTIVA)
                                        <div class="flex flex-wrap gap-2">
                                            <form method="POST" action="{{ route($ruta.'.reenviar', $tarjeta) }}">
                                                @csrf
                                                <input type="hidden" name="orden" value="{{ $o->orden }}">
                                                <button type="submit" class="btn btn-secundario px-3 text-sm">Reenviar solo a este ocupante</button>
                                            </form>
                                            <details class="w-full rounded-2xl border border-stone-200 p-3">
                                                <summary class="cursor-pointer font-bold">Corregir su teléfono o correo</summary>
                                                <form method="POST" action="{{ route($ruta.'.ocupante', $tarjeta) }}" class="mt-3 space-y-3">
                                                    @csrf
                                                    <input type="hidden" name="orden" value="{{ $o->orden }}">
                                                    <div class="grid gap-3 sm:grid-cols-2">
                                                        <x-campo nombre="telefono" etiqueta="Teléfono (WhatsApp)" ayuda="Con código de país. Vacío: no cambia.">
                                                            <input name="telefono" type="tel" inputmode="tel" maxlength="30" autocomplete="off" class="campo" placeholder="+58 412 0000000">
                                                        </x-campo>
                                                        <x-campo nombre="correo" etiqueta="Correo" ayuda="Vacío: no cambia.">
                                                            <input name="correo" type="email" maxlength="255" autocomplete="off" class="campo">
                                                        </x-campo>
                                                    </div>
                                                    <label class="flex min-h-12 items-center gap-2 font-semibold"><input type="checkbox" name="reenviar" value="1" class="size-5" checked> Reenviarle el ticket después de guardar</label>
                                                    <button type="submit" class="btn btn-primario min-h-12 w-full">Guardar en el ICG</button>
                                                </form>
                                            </details>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @error('ocupante')<p role="alert" class="font-bold text-red-800">{{ $message }}</p>@enderror
                    </div>
                @endif

                <div>
                    <h3 class="font-extrabold">Envíos</h3>
                    @if ($tarjeta->envios->isEmpty())
                        <p class="text-stone-600">Sin envíos.</p>
                    @else
                        <ul class="divide-y divide-stone-200">
                            @foreach ($tarjeta->envios->take(4) as $envio)
                                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <span class="font-semibold">{{ $envio->canal === \App\Models\Envio::CORREO ? 'Correo' : 'WhatsApp' }} · {{ $envio->destino_enmascarado }} · {{ $envio->tipo === \App\Models\Envio::REENVIO ? 'Reenvío' : 'Envío' }} · {{ $envio->created_at->format('d/m/Y H:i') }}</span>
                                    <span>
                                        <x-estado :activo="$envio->estado === \App\Models\Envio::ENVIADO" :si="$envio->nombreEstado()" :no="$envio->nombreEstado()" />
                                    </span>
                                    @if ($envio->ultimo_error && $envio->estado !== \App\Models\Envio::ENVIADO)
                                        <span class="w-full text-sm text-stone-600">{{ $envio->ultimo_error }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @if ($tarjeta->envios->count() > 4)
                            <a href="{{ route($ruta.'.envios', $tarjeta) }}" class="font-bold text-marca underline">Ver los {{ $tarjeta->envios->count() }} envíos</a>
                        @endif
                    @endif
                </div>

                @if ($tarjeta->estado === \App\Models\Tarjeta::ACTIVA)
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route($ruta.'.reenviar', $tarjeta) }}">
                            @csrf
                            <button type="submit" class="btn btn-primario min-h-12 px-4">{{ $tarjeta->esManual() ? 'Reenviar al beneficiario' : 'Reenviar a todos los ocupantes' }}</button>
                        </form>
                        @if ($tarjeta->linea !== null || $tarjeta->esManual())
                            <a href="{{ route($ruta.'.imprimir', $tarjeta) }}" target="_blank" rel="noopener" class="btn btn-secundario min-h-12 px-4">Imprimir (80 mm)</a>
                        @endif
                    </div>
                    @error('reenviar')<p role="alert" class="font-bold text-red-800">{{ $message }}</p>@enderror

                    <details class="rounded-2xl border border-stone-200 p-4" @error('motivo') open @enderror>
                        <summary class="cursor-pointer text-lg font-extrabold text-red-800">Solicitar anulación</summary>
                        <form method="POST" action="{{ route($ruta.'.anular', $tarjeta) }}" class="mt-4 space-y-4">
                            @csrf
                            <x-campo nombre="motivo" etiqueta="Motivo" ayuda="Lo verá {{ $tarjeta->esManual() ? 'el gerente' : 'el administrador' }}, que aprueba o rechaza la anulación.">
                                <textarea id="motivo" name="motivo" rows="3" minlength="10" maxlength="500" required class="campo" @error('motivo') aria-invalid="true" @enderror>{{ old('motivo') }}</textarea>
                            </x-campo>
                            <button type="submit" class="btn btn-peligro min-h-12 w-full">Solicitar anulación</button>
                        </form>
                    </details>
                @elseif ($tarjeta->estado === \App\Models\Tarjeta::ANULACION_SOLICITADA)
                    <p class="font-semibold text-amber-800">Anulación solicitada el {{ $tarjeta->anulacion_solicitada_en?->format('d/m/Y H:i') }}: espera la decisión {{ $tarjeta->esManual() ? 'del gerente' : 'del administrador' }}.</p>
                @endif
            </section>
        @endforeach

        {{ $tarjetas->links('components.paginacion') }}
    @endif
</x-layouts.app>
