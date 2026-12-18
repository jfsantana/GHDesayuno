{{-- Pantalla del cajero (SPEC §5.1, Fase 2.4). Nunca muestra número de reserva, contacto ni montos. --}}
<x-layouts.app titulo="Entregar desayunos">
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
            <x-escaner boton="Buscar tarjeta" />
        </section>

        <section data-vista="cargando" class="panel text-center text-lg font-bold" hidden>
            <p role="status" data-cargando-texto>Buscando la tarjeta…</p>
        </section>

        <section data-vista="tarjeta" class="panel space-y-4" hidden aria-live="polite">
            <div data-aviso class="rounded-2xl p-3 text-lg font-extrabold" role="status"></div>

            <div class="space-y-1" data-datos-tarjeta>
                <p class="text-2xl font-extrabold" data-titular></p>
                <p class="font-semibold text-stone-700"><span data-tipo></span> · <span class="font-mono tracking-widest" data-codigo></span> · <span data-estado></span></p>
                <p class="text-sm font-semibold text-stone-600">Vigencia: <span data-vigencia></span></p>
                <p class="text-sm font-semibold text-amber-800" data-ultima-lectura hidden>El ICG no respondió: se usa la última lectura guardada.</p>
            </div>

            <dl class="grid grid-cols-3 gap-2 text-center" data-hoy>
                <div class="rounded-2xl bg-stone-100 p-3"><dt class="text-xs font-bold text-stone-600">Le tocan hoy</dt><dd class="text-3xl font-extrabold" data-tocan></dd></div>
                <div class="rounded-2xl bg-stone-100 p-3"><dt class="text-xs font-bold text-stone-600">Entregados hoy</dt><dd class="text-3xl font-extrabold" data-entregados></dd></div>
                <div class="rounded-2xl bg-stone-100 p-3"><dt class="text-xs font-bold text-stone-600">Quedan hoy</dt><dd class="text-3xl font-extrabold" data-quedan></dd></div>
            </dl>

            <form class="space-y-3" data-entrega hidden>
                <div class="flex items-center justify-center gap-3">
                    <button type="button" class="btn btn-secundario size-14 text-2xl" data-menos aria-label="Uno menos">−</button>
                    <label class="sr-only" for="cantidad">Cantidad a entregar</label>
                    <input id="cantidad" type="number" inputmode="numeric" min="1" value="1" class="campo w-24 text-center text-3xl font-extrabold" data-cantidad>
                    <button type="button" class="btn btn-secundario size-14 text-2xl" data-mas aria-label="Uno más">+</button>
                </div>
                <button type="submit" class="btn btn-primario min-h-14 w-full text-xl" data-entregar>Entregar</button>
            </form>

            <button type="button" class="btn btn-secundario min-h-14 w-full" data-siguiente>Leer otra tarjeta</button>
        </section>
    </div>

    @push('scripts')
        @vite('resources/js/cajero.js')
    @endpush
</x-layouts.app>
