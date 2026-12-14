<x-layouts.guest titulo="Iniciar sesión">
    <x-alertas />

    <section class="panel">
        <h2 class="text-xl font-extrabold">Iniciar sesión</h2>

        <form method="POST" action="{{ route('login.store') }}" class="mt-4 space-y-4" data-acceso>
            @csrf

            <div>
                <label for="usuario" class="etiqueta">Usuario</label>
                <input id="usuario" name="usuario" type="text" value="{{ old('usuario') }}" class="campo"
                       placeholder="Ej. caja" maxlength="50" required
                       autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false">
            </div>

            {{-- Se muestra con JavaScript; sin él, el campo funciona como una contraseña normal. --}}
            <div role="group" aria-label="Tipo de clave" class="grid grid-cols-2 gap-1 rounded-2xl bg-stone-100 p-1" data-modos hidden>
                <button type="button" data-modo="clave" aria-pressed="true" class="btn text-stone-700 aria-pressed:bg-marca aria-pressed:text-marca-contraste">
                    Contraseña
                </button>
                <button type="button" data-modo="pin" aria-pressed="false" class="btn text-stone-700 aria-pressed:bg-marca aria-pressed:text-marca-contraste">
                    PIN
                </button>
            </div>

            <div>
                <label for="password" class="etiqueta">Contraseña o PIN</label>
                <div class="flex gap-2">
                    <input id="password" name="password" type="password" class="campo min-w-0 flex-1"
                           maxlength="255" required autocomplete="current-password" data-clave>
                    <button type="button" class="btn btn-secundario min-h-14 w-24 px-2" aria-pressed="false" aria-controls="password" data-ver-clave hidden>Ver</button>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2" data-teclado hidden>
                @foreach (range(1, 9) as $numero)
                    <button type="button" data-tecla="{{ $numero }}" class="btn btn-secundario min-h-14 text-2xl">{{ $numero }}</button>
                @endforeach
                <button type="button" data-tecla="limpiar" class="btn btn-secundario min-h-14">Limpiar</button>
                <button type="button" data-tecla="0" class="btn btn-secundario min-h-14 text-2xl">0</button>
                <button type="button" data-tecla="borrar" class="btn btn-secundario min-h-14">Borrar</button>
            </div>

            <label class="flex min-h-12 cursor-pointer items-center gap-3 font-bold text-stone-800">
                <input type="checkbox" name="recordar" value="1" class="size-6 accent-marca" @checked(old('recordar'))>
                Mantener mi sesión abierta
            </label>

            <button type="submit" class="btn btn-primario min-h-14 w-full text-lg">Entrar</button>
        </form>
    </section>

    <p class="text-center text-sm font-semibold text-stone-600">
        ¿Olvidaste tu clave? Pide ayuda al administrador.
    </p>
</x-layouts.guest>
