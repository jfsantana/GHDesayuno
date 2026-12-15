@php $nuevo = ! $usuario->exists; @endphp

<x-layouts.app :titulo="$nuevo ? 'Nuevo usuario' : 'Editar usuario'">
    <x-encabezado :titulo="$nuevo ? 'Nuevo usuario' : 'Editar usuario'" />

    <form method="POST" action="{{ $nuevo ? route('admin.usuarios.store') : route('admin.usuarios.update', $usuario) }}" class="panel max-w-2xl space-y-5" autocomplete="off">
        @csrf
        @unless ($nuevo)
            @method('PUT')
        @endunless

        <x-entrada nombre="name" etiqueta="Nombre y apellido" :valor="$usuario->name" maxlength="255" required />

        <x-entrada nombre="usuario" etiqueta="Usuario para entrar" :valor="$usuario->usuario" maxlength="50" required
                   autocapitalize="none" autocorrect="off" spellcheck="false" autocomplete="off"
                   ayuda="Sin espacios. Ej. maria.recepcion" />

        <x-entrada nombre="email" etiqueta="Correo (opcional)" type="email" :valor="$usuario->email" maxlength="255" />

        <x-campo nombre="rol" etiqueta="Rol" :ayuda="$esPropio ? 'No puedes cambiar tu propio rol.' : null">
            <select id="rol" name="rol" class="campo" required data-rol @disabled($esPropio) @error('rol') aria-invalid="true" @enderror>
                @foreach (\App\Models\User::rolesDelHotel() as $valor)
                    <option value="{{ $valor }}" @selected(old('rol', $usuario->rol) === $valor)>{{ (new \App\Models\User(['rol' => $valor]))->etiquetaRol() }}</option>
                @endforeach
            </select>
        </x-campo>

        <div data-campo-restaurante data-roles="{{ implode(',', \App\Models\User::ROLES_RESTAURANTE) }}">
            <x-campo nombre="restaurante_id" etiqueta="Restaurante" ayuda="Solo para cajero y administrativo de restaurante.">
                <select id="restaurante_id" name="restaurante_id" class="campo" @error('restaurante_id') aria-invalid="true" @enderror>
                    <option value="">Elige un restaurante…</option>
                    @foreach ($restaurantes as $restaurante)
                        <option value="{{ $restaurante->id }}" @selected((string) old('restaurante_id', $usuario->restaurante_id) === (string) $restaurante->id)>
                            {{ $restaurante->nombre }}{{ $restaurante->activo ? '' : ' (inactivo)' }}
                        </option>
                    @endforeach
                </select>
            </x-campo>
        </div>

        <x-campo nombre="password" :etiqueta="$nuevo ? 'Contraseña' : 'Nueva contraseña'"
                 :ayuda="($nuevo ? '' : 'Déjalo vacío para conservar la actual. ').'Mínimo '.\App\Http\Requests\Admin\UsuarioRequest::MIN_CLAVE.' caracteres.'">
            <div class="flex gap-2">
                <input id="password" name="password" type="password" class="campo min-w-0 flex-1" maxlength="72"
                       autocomplete="new-password" @required($nuevo) @error('password') aria-invalid="true" @enderror>
                <button type="button" class="btn btn-secundario min-h-14 w-24 px-2" aria-pressed="false" aria-controls="password" data-ver-clave hidden>Ver</button>
            </div>
        </x-campo>

        <x-interruptor nombre="activo" etiqueta="Puede iniciar sesión" :marcado="$usuario->activo" :disabled="$esPropio"
                       :ayuda="$esPropio ? 'No puedes desactivar tu propia cuenta.' : null" />

        <x-acciones-formulario :cancelar="route('admin.usuarios.index')" />
    </form>
</x-layouts.app>
