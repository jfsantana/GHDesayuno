<x-layouts.guest titulo="Iniciar sesión">
    <x-alertas />

    <section class="panel">
        <h2 class="text-xl font-extrabold">Iniciar sesión</h2>

        <form method="POST" action="{{ route('login.store') }}" class="mt-4 space-y-4">
            @csrf

            <div>
                <label for="usuario" class="etiqueta">Usuario</label>
                <input id="usuario" name="usuario" type="text" value="{{ old('usuario') }}" class="campo"
                       placeholder="Ej. recepcion" maxlength="50" required
                       autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false">
            </div>

            <div>
                <label for="password" class="etiqueta">Contraseña</label>
                <div class="flex gap-2">
                    <input id="password" name="password" type="password" class="campo min-w-0 flex-1"
                           maxlength="255" required autocomplete="current-password">
                    <button type="button" class="btn btn-secundario min-h-14 w-24 px-2" aria-pressed="false" aria-controls="password" data-ver-clave hidden>Ver</button>
                </div>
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
