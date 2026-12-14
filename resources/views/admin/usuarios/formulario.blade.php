@php $nuevo = ! $usuario->exists; @endphp

<x-layouts.app :titulo="$nuevo ? 'Nueva persona' : 'Editar persona'">
    <x-admin.encabezado :titulo="$nuevo ? 'Nueva persona' : 'Editar persona'" />

    <form method="POST" action="{{ $nuevo ? route('admin.usuarios.store') : route('admin.usuarios.update', $usuario) }}" class="panel max-w-2xl space-y-5" autocomplete="off">
        @csrf
        @unless ($nuevo)
            @method('PUT')
        @endunless

        <x-entrada nombre="name" etiqueta="Nombre y apellido" :valor="$usuario->name" maxlength="255" required />

        <x-entrada nombre="usuario" etiqueta="Usuario para entrar" :valor="$usuario->usuario" maxlength="50" required
                   autocapitalize="none" autocorrect="off" spellcheck="false" autocomplete="off"
                   ayuda="Sin espacios. Ej. maria, puesto2" />

        <x-entrada nombre="email" etiqueta="Correo (opcional)" type="email" :valor="$usuario->email" maxlength="255" />

        <x-campo nombre="rol" etiqueta="Rol" :ayuda="$esPropio ? 'No puedes cambiar tu propio rol.' : null">
            <select id="rol" name="rol" class="campo" required data-rol @disabled($esPropio) @error('rol') aria-invalid="true" @enderror>
                @foreach (['puesto' => 'Puesto: entrega productos', 'caja' => 'Caja: cobra y activa tarjetas', 'admin' => 'Administrador: gestiona todo'] as $valor => $texto)
                    <option value="{{ $valor }}" @selected(old('rol', $usuario->rol) === $valor)>{{ $texto }}</option>
                @endforeach
            </select>
        </x-campo>

        <div data-campo-puesto>
            <x-campo nombre="puesto_id" etiqueta="Puesto asignado"
                     :ayuda="$evento ? 'Obligatorio para el rol Puesto. Evento: '.$evento->nombre : 'No hay un evento activo: actívalo y crea sus puestos para poder asignarlos.'">
                <select id="puesto_id" name="puesto_id" class="campo" @error('puesto_id') aria-invalid="true" @enderror>
                    <option value="">Elige un puesto…</option>
                    @foreach ($puestos as $puesto)
                        <option value="{{ $puesto->id }}" @selected((string) old('puesto_id', $usuario->puesto_id) === (string) $puesto->id)>
                            {{ $puesto->nombre }}{{ $evento && $puesto->evento_id === $evento->id ? '' : ' (de otro evento)' }}
                        </option>
                    @endforeach
                </select>
            </x-campo>
        </div>

        <x-campo nombre="password" :etiqueta="$nuevo ? 'Contraseña o PIN' : 'Nueva contraseña o PIN'"
                 :ayuda="($nuevo ? '' : 'Déjalo vacío para conservar la actual. ').'Caja y puesto: mínimo 4 (recomendado 6 o más). Administrador: mínimo 8.'">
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
