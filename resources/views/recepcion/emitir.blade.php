{{-- Emitir tarjeta (SPEC §3.1). El sistema no vende: emite los desayunos que da la regla DI (DECISIONES §2.17). --}}
<x-layouts.app titulo="Emitir tarjeta">
    <x-encabezado titulo="Emitir tarjeta" :subtitulo="$hotel ? 'Desayuno '.$hotel->horarioDesayuno() : null" />


    <section class="panel">
        <form method="POST" action="{{ route('recepcion.emitir.consultar') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            @csrf
            <x-campo nombre="numero" etiqueta="Número de reserva" class="flex-1" :ayuda="'Serie del ICG: '.$serie">
                <input id="numero" name="numero" inputmode="numeric" pattern="\d{1,9}" maxlength="9" required autocomplete="off"
                       value="{{ old('numero', $numero) }}" class="campo text-xl font-bold" @error('numero') aria-invalid="true" @enderror>
            </x-campo>
            <button type="submit" class="btn btn-primario min-h-12">Consultar</button>
        </form>
    </section>

    @isset($error)
        <section role="alert" class="panel border-2 border-red-600 bg-red-50 font-bold text-red-900">{{ $error }}</section>
    @endisset

    @isset($reserva)
        <section class="panel space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-bold text-stone-600">Reserva {{ $reserva->numero }} · serie {{ $serie }}</p>
                    <h2 class="text-xl font-extrabold">{{ $reserva->titular ?? 'Sin titular en el ICG' }}</h2>
                </div>
                <x-estado :activo="$motivo === null" si="Tiene desayuno" no="Sin desayuno" />
            </div>

            @if ($motivo)
                <p role="alert" class="rounded-2xl border-2 border-amber-500 bg-amber-100 p-4 font-bold text-amber-950">{{ $motivo }}</p>
            @else
                @php([$desde, $hasta] = $reserva->vigencia($hoy))
                <dl class="grid gap-3 sm:grid-cols-3">
                    <div><dt class="text-sm font-bold text-stone-600">Habitaciones</dt>
                        <dd class="font-extrabold">
                            @foreach ($reserva->lineasConDerecho($hoy) as $linea)
                                <span class="block">{{ $linea->habitacion }} · {{ $linea->pax }} {{ $linea->pax === 1 ? 'adulto' : 'adultos' }}@if ($linea->ninos) y {{ $linea->ninos }} {{ $linea->ninos === 1 ? 'niño' : 'niños' }}@endif</span>
                            @endforeach
                        </dd></div>
                    <div><dt class="text-sm font-bold text-stone-600">Vigencia</dt>
                        <dd class="font-extrabold">{{ $desde->format('d/m/Y') }} al {{ $hasta->format('d/m/Y') }}</dd></div>
                    <div><dt class="text-sm font-bold text-stone-600">Desayunos de hoy</dt>
                        <dd class="text-2xl font-extrabold">{{ $reserva->desayunosDelDia($hoy, $hotel?->desayuno_cierre ?? '10:30') }}</dd></div>
                </dl>
            @endif
        </section>

        @if ($tarjeta)
            <section class="panel space-y-4" aria-labelledby="tarjeta-activa">
                <div class="flex flex-col items-center gap-4 sm:flex-row sm:items-start">
                    <div class="size-44 shrink-0 rounded-xl bg-white p-2" data-qr="{{ $tarjeta->urlConsulta() }}" role="img" aria-label="Código QR de la tarjeta {{ $tarjeta->codigo }}"></div>
                    <div class="space-y-2 text-center sm:text-left">
                        <h2 id="tarjeta-activa" class="text-lg font-extrabold">{{ $emitida ? 'Tarjeta emitida' : 'Esta reserva ya tiene una tarjeta activa' }}</h2>
                        <p class="font-mono text-4xl font-extrabold tracking-widest">{{ $tarjeta->codigo }}</p>
                        <p class="font-semibold text-stone-700">Vigente del {{ $tarjeta->valido_desde->format('d/m/Y') }} al {{ $tarjeta->valido_hasta->format('d/m/Y') }}</p>
                        @if ($estado)
                            <p class="font-bold">Hoy: {{ $estado->hoy }} · entregados {{ $estado->entregadosHoy }} · pendientes {{ $estado->pendientesHoy }}</p>
                            @if ($estado->hoyCerrado)
                                <p class="text-sm font-semibold text-amber-800">El desayuno de hoy ya cerró ({{ $hotel?->desayuno_cierre }}).</p>
                            @endif
                            <p class="text-sm font-semibold text-stone-600">En la estadía: entregados {{ $estado->entregadosEstadia }} · pendientes {{ $estado->pendientesEstadia }}</p>
                        @endif
                    </div>
                </div>

                @if ($tarjeta->estado === \App\Models\Tarjeta::ACTIVA && ! $emitida)
                    <form method="POST" action="{{ route('recepcion.reenviar', $tarjeta) }}" class="space-y-4 border-t border-stone-200 pt-4">
                        @csrf
                        @include('recepcion._contacto')
                        <button type="submit" class="btn btn-primario min-h-14 w-full">Reenviar por correo y WhatsApp</button>
                    </form>
                @endif
            </section>

            <script src="{{ config('librerias.qrcode.src') }}" integrity="{{ config('librerias.qrcode.integrity') }}" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
            <script>
                document.querySelectorAll('[data-qr]').forEach((caja) => {
                    if (window.QRCode) new window.QRCode(caja, { text: caja.dataset.qr, width: 160, height: 160, correctLevel: window.QRCode.CorrectLevel.M });
                });
            </script>
        @elseif ($motivo === null)
            <section class="panel">
                <form method="POST" action="{{ route('recepcion.emitir.store') }}" class="space-y-4">
                    @csrf
                    @include('recepcion._contacto')
                    <button type="submit" class="btn btn-primario min-h-14 w-full">Emitir y enviar tarjeta</button>
                </form>
            </section>
        @endif

        <form method="POST" action="{{ route('recepcion.emitir.limpiar') }}">
            @csrf
            <button type="submit" class="btn btn-secundario w-full">Consultar otra reserva</button>
        </form>
    @endisset
</x-layouts.app>
