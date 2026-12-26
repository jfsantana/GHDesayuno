{{-- Pantalla del cajero (SPEC §5.1, Fase 2.4; V0.1 R20 a R22, Fase 4.5). Muestra reserva y ocupantes; nunca contacto ni montos. --}}
<x-layouts.app titulo="Entregar comidas">
    <div class="space-y-4" data-cajero>
        <script type="application/json" data-cajero-datos>@json($datos)</script>

        <p class="rounded-2xl bg-acento p-3 text-center text-lg font-extrabold text-acento-contraste">
            @if ($restaurante)
                Estás entregando en {{ $restaurante->nombre }}
            @else
                Tu usuario no tiene restaurante asignado: no puede entregar.
            @endif
        </p>

        <p role="alert" class="rounded-2xl border-2 border-red-600 bg-red-50 p-3 font-bold text-red-900" data-error hidden></p>

        <section data-vista="escanear" class="panel">
            <x-escaner boton="Buscar" etiqueta="O escribe el código de la tarjeta o el número de habitación" ejemplo="Ej. JY3PF3 o 204" />
        </section>

        <section data-vista="cargando" class="panel text-center text-lg font-bold" hidden>
            <p role="status" data-cargando-texto>Buscando la tarjeta…</p>
        </section>

        <section data-vista="tarjeta" class="panel space-y-4" hidden aria-live="polite">
            <div data-aviso class="rounded-2xl p-3 text-lg font-extrabold" role="status"></div>

            <div role="alert" class="space-y-1 rounded-2xl border-4 border-amber-500 bg-amber-100 p-4 text-amber-950" data-vip hidden>
                <p class="text-2xl font-extrabold">★ Carta blanca (VIP)</p>
                <p class="font-bold" data-vip-limite></p>
                <p class="text-sm font-semibold">Lo que entregues por carta blanca se registra en el sistema del restaurante.</p>
            </div>

            <div class="space-y-1" data-datos-tarjeta>
                <p class="text-2xl font-extrabold" data-titular></p>
                <p class="font-semibold text-stone-700"><span data-tipo></span> · <span class="font-mono tracking-widest" data-codigo></span> · <span data-estado></span></p>
                <p class="text-sm font-semibold text-stone-600">Vigencia: <span data-vigencia></span></p>
                <p class="font-semibold text-stone-700" data-reserva hidden></p>
                <ul class="text-lg font-bold" data-ocupantes hidden></ul>
                <p class="text-sm font-semibold text-amber-800" data-sin-icg hidden>El ICG no respondió: sin ocupantes ni carta blanca por ahora. Puedes entregar igual.</p>
                <p class="text-sm font-semibold text-amber-800" data-ultima-lectura hidden>El ICG no respondió: se usa la última lectura guardada.</p>
            </div>

            <dl class="grid grid-cols-3 gap-2 text-center" data-hoy>
                <div class="rounded-2xl bg-stone-100 p-3"><dt class="text-xs font-bold text-stone-600">Le tocan hoy</dt><dd class="text-3xl font-extrabold" data-tocan></dd></div>
                <div class="rounded-2xl bg-stone-100 p-3"><dt class="text-xs font-bold text-stone-600">Entregados hoy</dt><dd class="text-3xl font-extrabold" data-entregados></dd></div>
                <div class="rounded-2xl bg-stone-100 p-3"><dt class="text-xs font-bold text-stone-600">Quedan hoy</dt><dd class="text-3xl font-extrabold" data-quedan></dd></div>
            </dl>
            <p class="text-center font-semibold text-stone-700" data-adicionales hidden></p>

            {{-- Fase 4.8: una fila por comida del ticket; solo las que están en su horario se pueden entregar. --}}
            <form class="space-y-3" data-entrega hidden>
                <ul class="space-y-2" data-comidas></ul>
                <button type="submit" class="btn btn-primario min-h-14 w-full text-xl" data-entregar>Entregar</button>
            </form>

            <template data-plantilla-comida>
                <li class="rounded-2xl border-2 border-stone-300 p-3" data-comida>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="text-xl font-extrabold" data-comida-nombre></p>
                            <p class="text-sm font-semibold text-stone-600" data-comida-detalle></p>
                        </div>
                        <div class="flex items-center gap-2" data-comida-selector>
                            <button type="button" class="btn btn-secundario size-12 text-2xl" data-menos>−</button>
                            <input type="number" inputmode="numeric" min="0" value="0" class="campo w-20 text-center text-2xl font-extrabold" data-cantidad>
                            <button type="button" class="btn btn-secundario size-12 text-2xl" data-mas>+</button>
                        </div>
                    </div>
                </li>
            </template>

            <button type="button" class="btn btn-secundario min-h-14 w-full" data-siguiente>Leer otra tarjeta</button>
        </section>
    </div>

    @push('scripts')
        @vite('resources/js/cajero.js')
    @endpush
</x-layouts.app>
