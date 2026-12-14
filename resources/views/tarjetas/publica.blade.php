{{-- Consulta pública del cliente: se abre al escanear el QR con la cámara del celular. --}}
@php
    $estado = $tarjeta?->estado;
    // Un evento vencido invalida todas sus tarjetas, sin importar su estado.
    $vencida = (bool) $tarjeta?->evento->estaVencido();
    $conPedido = ! $vencida && in_array($estado, ['activa', 'completada'], true);
@endphp

<!DOCTYPE html>
<html lang="es">
<x-layouts.head :marca="$marca" :titulo="$conPedido ? 'Tu pedido' : 'Tarjeta'" />
<body class="min-h-dvh bg-[#fffaf0] font-sans text-stone-900 antialiased">
    <x-banderines />

    <main class="mx-auto w-full max-w-md space-y-4 px-4 pb-10">
        <header class="flex flex-col items-center text-center">
            <x-logo-empresa :marca="$marca" class="size-24 text-3xl shadow-md" />

            <p class="mt-3 text-2xl font-extrabold text-balance wrap-break-word">{{ $marca->nombre }}</p>

            @if ($evento = $tarjeta?->evento ?? $marca->evento)
                <p class="mt-2 max-w-full rounded-full bg-acento px-4 py-1.5 text-sm font-extrabold wrap-break-word text-acento-contraste">
                    {{ $evento->nombre }}
                </p>
            @endif
        </header>

        {{-- Se refresca solo mientras queden retiros (ver resources/js/app.js). --}}
        <div class="space-y-4" data-contenido @if ($conPedido && $pendiente > 0) data-en-vivo @endif>
            @if (! $tarjeta)
                <section class="panel flex flex-col items-center py-8 text-center">
                    <span class="flex size-16 items-center justify-center rounded-2xl bg-amber-100 text-amber-900">
                        <x-icono nombre="alerta" class="size-8" />
                    </span>
                    <h1 class="mt-4 text-2xl font-extrabold">No encontramos esta tarjeta</h1>
                    <p class="mt-2 text-lg font-semibold text-stone-700">Vuelve a escanear el código QR. Si sigue igual, acércate a la caja y con gusto te ayudamos.</p>
                </section>
            @elseif ($vencida)
                <section class="panel flex flex-col items-center border-2 border-red-700! py-8 text-center">
                    <span class="flex size-16 items-center justify-center rounded-2xl bg-red-700 text-white">
                        <x-icono nombre="alerta" class="size-8" />
                    </span>
                    <h1 class="mt-4 text-3xl font-extrabold text-balance text-red-800">Código no válido</h1>
                    <p class="mt-1 text-xl font-extrabold">Evento finalizado</p>
                    <p class="mt-3 text-lg font-semibold text-stone-700">{{ \App\Models\Evento::MENSAJE_VENCIDO }}</p>
                    <p class="mt-2 text-sm font-bold text-stone-600">
                        Venció el {{ $tarjeta->evento->fecha_vencimiento->isoFormat('D [de] MMMM [de] YYYY, h:mm a') }}
                    </p>
                </section>
            @elseif ($estado === 'anulada')
                <section class="panel flex flex-col items-center py-8 text-center">
                    <span class="flex size-16 items-center justify-center rounded-2xl bg-red-100 text-red-800">
                        <x-icono nombre="alerta" class="size-8" />
                    </span>
                    <h1 class="mt-4 text-2xl font-extrabold">Esta tarjeta fue anulada</h1>
                    <p class="mt-2 text-lg font-semibold text-stone-700">Ya no se puede usar. Acércate a la caja y con gusto te ayudamos.</p>
                </section>
            @elseif ($estado === 'virgen')
                <section class="panel flex flex-col items-center py-8 text-center">
                    <span class="flex size-20 items-center justify-center rounded-3xl bg-marca text-marca-contraste">
                        <x-icono nombre="caja" class="size-10" />
                    </span>
                    <h1 class="mt-4 text-3xl font-extrabold">¡Bienvenido!</h1>
                    <p class="mt-2 text-lg font-bold text-stone-700">Esta tarjeta aún no ha sido activada. Acércate a la caja para cargar tu pedido.</p>
                </section>
            @else
                <section class="relative rounded-3xl bg-white shadow-md ring-1 ring-stone-200">
                    <div class="px-5 pt-5 pb-4 text-center">
                        <p class="text-sm font-extrabold tracking-widest text-stone-600">COMPRA DE:</p>
                        <h1 class="mt-1 text-3xl leading-tight font-extrabold text-balance wrap-anywhere uppercase">{{ $tarjeta->nombre_cliente ?: 'Sin nombre' }}</h1>
                    </div>

                    {{-- Perforación del ticket --}}
                    <div class="relative" aria-hidden="true">
                        <div class="mx-5 border-t-2 border-dashed border-stone-300"></div>
                        <span class="absolute top-1/2 -left-3 size-6 -translate-y-1/2 rounded-full bg-[#fffaf0] shadow-inner"></span>
                        <span class="absolute top-1/2 -right-3 size-6 -translate-y-1/2 rounded-full bg-[#fffaf0] shadow-inner"></span>
                    </div>

                    <div class="px-5 pt-4 pb-5">
                        @if ($comprado)
                            <p class="text-center text-2xl font-extrabold">Retirado {{ $retirado }} de {{ $comprado }}</p>
                            <div class="mt-2 h-6 overflow-hidden rounded-full bg-stone-200 ring-1 ring-stone-300"
                                 role="progressbar" aria-label="Retirado {{ $retirado }} de {{ $comprado }}"
                                 aria-valuemin="0" aria-valuemax="{{ $comprado }}" aria-valuenow="{{ $retirado }}">
                                <div class="h-full rounded-full bg-emerald-600" style="width: {{ round($retirado * 100 / $comprado, 2) }}%"></div>
                            </div>
                        @else
                            <p class="text-center text-lg font-bold">Todavía no hay productos cargados. Consulta en la caja.</p>
                        @endif
                    </div>
                </section>

                @if ($pendiente > 0)
                    <p role="status" class="rounded-2xl border-2 border-amber-500 bg-amber-100 p-4 text-center text-lg font-extrabold text-amber-950">
                        {{ $pendiente === 1 ? 'Te falta retirar 1 cosa.' : "Te faltan retirar {$pendiente} cosas." }}
                        Muestra esta pantalla en el puesto indicado.
                    </p>
                @elseif ($comprado)
                    <div role="status" class="rounded-2xl bg-emerald-700 p-5 text-center text-white shadow-md">
                        <p class="text-4xl" aria-hidden="true">🎉🎊</p>
                        <p class="mt-1 text-2xl font-extrabold">¡Ya retiraste todo!</p>
                        <p class="font-bold">Gracias por colaborar. ¡Que lo disfrutes!</p>
                    </div>
                @endif

                @if ($items->isNotEmpty())
                    <ul class="space-y-3" aria-label="Tus productos">
                        @foreach ($items as $item)
                            @php
                                $retiro = $item->estadoRetiro();
                                $entregados = min($item->cantidad_retirada, $item->cantidad_comprada);
                                $puesto = $item->producto->puesto;
                            @endphp
                            <li @class(['rounded-2xl border-2 p-4 shadow-sm', 'border-amber-400 bg-white' => $retiro !== 'retirado', 'border-stone-200 bg-stone-100' => $retiro === 'retirado'])>
                                <div class="flex items-start gap-3">
                                    <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-stone-900 text-xl font-extrabold text-white">
                                        {{ $item->cantidad_comprada }}<span class="text-sm">×</span>
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-lg leading-tight font-extrabold wrap-break-word">{{ $item->producto->nombre }}</p>
                                        <p class="font-semibold text-stone-700">Retirado {{ $entregados }} de {{ $item->cantidad_comprada }}</p>
                                    </div>
                                    <span @class([
                                        'shrink-0 rounded-full px-3 py-1 text-sm font-extrabold',
                                        'bg-amber-200 text-amber-950' => $retiro === 'pendiente',
                                        'bg-sky-200 text-sky-950' => $retiro === 'parcial',
                                        'bg-emerald-200 text-emerald-950' => $retiro === 'retirado',
                                    ])>{{ ucfirst($retiro) }}</span>
                                </div>

                                <p @class(['mt-3 flex items-start gap-2 rounded-xl px-3 py-2', 'bg-marca text-marca-contraste' => $retiro !== 'retirado', 'bg-stone-200 text-stone-700' => $retiro === 'retirado'])>
                                    <x-icono nombre="puesto" class="mt-0.5 size-5" />
                                    <span class="min-w-0 wrap-break-word">
                                        <span class="block text-xs font-bold">{{ $retiro === 'retirado' ? 'Puesto de retiro' : 'Retira en' }}</span>
                                        <span class="block leading-tight font-extrabold">{{ $puesto->nombre }}</span>
                                        @if ($puesto->ubicacion)
                                            <span class="block text-sm font-semibold">{{ $puesto->ubicacion }}</span>
                                        @endif
                                    </span>
                                </p>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <a href="{{ route('tarjeta.publica', $tarjeta) }}" class="btn btn-secundario w-full">Actualizar</a>

                <p class="rounded-2xl border-2 border-dashed border-stone-400 bg-white p-4 text-center font-extrabold">
                    Si pierdes tu tarjeta, acércate a la caja y di tu nombre
                </p>
            @endif

            @if ($tarjeta)
                <p class="text-center text-sm font-bold text-stone-600">
                    Código de tarjeta:
                    <span class="font-mono text-base tracking-[0.3em] text-stone-900">{{ $tarjeta->codigo }}</span>
                </p>
            @endif
        </div>

        {{-- Fuera de la zona que se refresca sola, y siempre al final. --}}
        <x-venecode.credito class="mt-6" />
    </main>
</body>
</html>
