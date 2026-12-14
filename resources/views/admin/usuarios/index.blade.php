<x-layouts.app titulo="Equipo">
    <x-admin.encabezado titulo="Equipo" subtitulo="Quién puede entrar y qué puede hacer.">
        <x-boton-nuevo :href="route('admin.usuarios.create')">Nueva persona</x-boton-nuevo>
    </x-admin.encabezado>

    @if ($usuarios->isEmpty())
        <x-vacio icono="equipo" titulo="Todavía no hay equipo">
            <p>Agrega a quienes atenderán la caja y los puestos.</p>
        </x-vacio>
    @else
        <table class="tabla">
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th>Usuario</th>
                    <th>Rol</th>
                    <th>Puesto</th>
                    <th>Estado</th>
                    <th><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($usuarios as $usuario)
                    <tr>
                        <td class="tabla-titulo">{{ $usuario->name }}</td>
                        <td data-label="Usuario"><span>{{ $usuario->usuario }}</span></td>
                        <td data-label="Rol"><span>{{ $usuario->etiquetaRol() }}</span></td>
                        <td data-label="Puesto">
                            @if ($usuario->rol !== 'puesto')
                                <span>—</span>
                            @elseif ($evento && $usuario->puesto?->evento_id === $evento->id)
                                <span>{{ $usuario->puesto->nombre }}</span>
                            @else
                                <span class="rounded-lg bg-amber-100 px-2 py-1 text-sm font-extrabold text-amber-950">Sin puesto en el evento activo</span>
                            @endif
                        </td>
                        <td data-label="Estado"><x-estado :activo="$usuario->activo" /></td>
                        <td class="tabla-acciones">
                            <div class="acciones">
                                <x-boton-editar :href="route('admin.usuarios.edit', $usuario)" :nombre="$usuario->name" />
                                @unless ($usuario->is(auth()->user()))
                                    <x-boton-eliminar :accion="route('admin.usuarios.destroy', $usuario)" :nombre="$usuario->name" />
                                @endunless
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-layouts.app>
