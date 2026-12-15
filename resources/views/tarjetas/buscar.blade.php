{{-- Buscar tarjeta (SPEC §3.3): por número de reserva o código. Recepción y administración. --}}
<x-layouts.app titulo="Buscar tarjeta">
    <x-encabezado titulo="Buscar tarjeta" subtitulo="Por número de reserva o por código de la tarjeta" />

    <section class="panel">
        <form method="POST" action="{{ route($ruta.'.buscar') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            @csrf
            <x-campo nombre="termino" etiqueta="Número de reserva o código" class="flex-1" ayuda="Ej. 12345 o ABC234">
                <input id="termino" name="termino" maxlength="12" required autocomplete="off" autocapitalize="characters"
                       value="{{ old('termino', $numero) }}" class="campo text-xl font-bold uppercase" @error('termino') aria-invalid="true" @enderror>
            </x-campo>
            <button type="submit" class="btn btn-primario min-h-12">Buscar</button>
        </form>
    </section>

    @if ($ref)
        <section class="panel space-y-1">
            <p class="text-sm font-bold text-stone-600">Reserva {{ $ref->num_reserva }}</p>
            <h2 class="text-xl font-extrabold">{{ $ref->nombre_titular ?: 'Sin titular' }}</h2>
            @if ($ref->alerta_cancelacion_en)
                <p role="alert" class="mt-2 rounded-2xl border-2 border-amber-500 bg-amber-100 p-3 font-bold text-amber-950">
                    Aviso del ICG del {{ $ref->alerta_cancelacion_en->format('d/m/Y H:i') }}: la reserva cambió y ya no da desayuno. Revisa la reserva.
                </p>
            @endif
            @if ($deFoto ?? false)
                <p class="text-sm font-semibold text-amber-800">El ICG no respondió: los desayunos se calculan con la última lectura.</p>
            @endif
        </section>

        @foreach ($tarjetas as $tarjeta)
            @php($estado = $estados[$tarjeta->id])
            <section class="panel space-y-4" aria-labelledby="tarjeta-{{ $tarjeta->id }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 id="tarjeta-{{ $tarjeta->id }}" class="font-mono text-2xl font-extrabold tracking-widest">{{ $tarjeta->codigo }}</h2>
                        <p class="text-sm font-semibold text-stone-600">
                            Emitida el {{ $tarjeta->emitida_en?->format('d/m/Y H:i') }} · {{ $tarjeta->origen === \App\Models\Tarjeta::API_ICG ? 'API ICG' : 'Recepción' }}
                            · vigente del {{ $tarjeta->valido_desde->format('d/m/Y') }} al {{ $tarjeta->valido_hasta->format('d/m/Y') }}
                        </p>
                    </div>
                    <x-estado :activo="$tarjeta->estado === \App\Models\Tarjeta::ACTIVA" :si="$tarjeta->nombreEstado()" :no="$tarjeta->nombreEstado()" />
                </div>

                @if ($tarjeta->motivo_anulacion)
                    <p class="font-semibold text-stone-700">Motivo de la anulación: {{ $tarjeta->motivo_anulacion }}</p>
                @endif

                <dl class="grid grid-cols-2 gap-2 text-center sm:grid-cols-5">
                    <div><dt class="text-xs font-bold text-stone-600">Hoy le corresponden</dt><dd class="text-2xl font-extrabold">{{ $estado->hoy }}</dd></div>
                    <div><dt class="text-xs font-bold text-stone-600">Entregados hoy</dt><dd class="text-2xl font-extrabold">{{ $estado->entregadosHoy }}</dd></div>
                    <div><dt class="text-xs font-bold text-stone-600">Pendientes hoy</dt><dd class="text-2xl font-extrabold">{{ $estado->pendientesHoy }}</dd></div>
                    <div><dt class="text-xs font-bold text-stone-600">Entregados en la estadía</dt><dd class="text-2xl font-extrabold">{{ $estado->entregadosEstadia }}</dd></div>
                    <div><dt class="text-xs font-bold text-stone-600">Pendientes en la estadía</dt><dd class="text-2xl font-extrabold">{{ $estado->pendientesEstadia }}</dd></div>
                </dl>
                @if ($estado->hoyCerrado)
                    <p class="text-sm font-semibold text-amber-800">El desayuno de hoy ya cerró.</p>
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
                    <details class="rounded-2xl border border-stone-200 p-4" @if ($errors->has('reenviar') || $errors->has('canales')) open @endif>
                        <summary class="cursor-pointer text-lg font-extrabold">Reenviar</summary>
                        <form method="POST" action="{{ route($ruta.'.reenviar', $tarjeta) }}" class="mt-4 space-y-4">
                            @csrf
                            <fieldset class="flex flex-wrap gap-4">
                                <legend class="etiqueta">Por dónde</legend>
                                <label class="flex min-h-12 items-center gap-2 font-semibold"><input type="checkbox" name="canales[]" value="CORREO" class="size-5" @checked(in_array('CORREO', old('canales', ['CORREO', 'WHATSAPP'])))> Correo</label>
                                <label class="flex min-h-12 items-center gap-2 font-semibold"><input type="checkbox" name="canales[]" value="WHATSAPP" class="size-5" @checked(in_array('WHATSAPP', old('canales', ['CORREO', 'WHATSAPP'])))> WhatsApp</label>
                            </fieldset>
                            @include('recepcion._contacto')
                            <button type="submit" class="btn btn-primario min-h-12 w-full">Reenviar el mismo código y QR</button>
                        </form>
                    </details>

                    <details class="rounded-2xl border border-stone-200 p-4" @error('motivo') open @enderror>
                        <summary class="cursor-pointer text-lg font-extrabold text-red-800">Solicitar anulación</summary>
                        <form method="POST" action="{{ route($ruta.'.anular', $tarjeta) }}" class="mt-4 space-y-4">
                            @csrf
                            <x-campo nombre="motivo" etiqueta="Motivo" ayuda="Lo verá el administrador, que aprueba o rechaza la anulación.">
                                <textarea id="motivo" name="motivo" rows="3" minlength="10" maxlength="500" required class="campo" @error('motivo') aria-invalid="true" @enderror>{{ old('motivo') }}</textarea>
                            </x-campo>
                            <button type="submit" class="btn btn-peligro min-h-12 w-full">Solicitar anulación</button>
                        </form>
                    </details>
                @elseif ($tarjeta->estado === \App\Models\Tarjeta::ANULACION_SOLICITADA)
                    <p class="font-semibold text-amber-800">Anulación solicitada el {{ $tarjeta->anulacion_solicitada_en?->format('d/m/Y H:i') }}: espera la decisión del administrador.</p>
                @endif
            </section>
        @endforeach

        {{ $tarjetas->links('components.paginacion') }}
    @endif
</x-layouts.app>
