<x-layouts.app titulo="Usuarios">
    <x-encabezado titulo="Usuarios" subtitulo="Quién puede entrar y qué puede hacer.">
        <x-boton-nuevo :href="route('admin.usuarios.create')">Nuevo usuario</x-boton-nuevo>
    </x-encabezado>

    <form method="GET" action="{{ route('admin.usuarios.index') }}" class="panel grid gap-3 sm:grid-cols-4 sm:items-end">
        <div class="sm:col-span-2">
            <label for="buscar" class="etiqueta">Buscar</label>
            <input id="buscar" name="buscar" type="search" value="{{ $filtros['buscar'] ?? '' }}" class="campo" placeholder="Nombre o usuario" maxlength="100">
        </div>
        <div>
            <label for="filtro-rol" class="etiqueta">Rol</label>
            <select id="filtro-rol" name="rol" class="campo">
                <option value="">Todos</option>
                @foreach (\App\Models\User::rolesDelHotel() as $valor)
                    <option value="{{ $valor }}" @selected(($filtros['rol'] ?? null) === $valor)>{{ (new \App\Models\User(['rol' => $valor]))->etiquetaRol() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filtro-estado" class="etiqueta">Estado</label>
            <select id="filtro-estado" name="estado" class="campo">
                <option value="">Todos</option>
                <option value="activo" @selected(($filtros['estado'] ?? null) === 'activo')>Activos</option>
                <option value="inactivo" @selected(($filtros['estado'] ?? null) === 'inactivo')>Inactivos</option>
            </select>
        </div>
        <div class="flex gap-2 sm:col-span-4 sm:justify-end">
            <a href="{{ route('admin.usuarios.index') }}" class="btn btn-secundario px-4">Limpiar</a>
            <button type="submit" class="btn btn-primario px-6">Filtrar</button>
        </div>
    </form>

    @if ($usuarios->isEmpty())
        <x-vacio icono="equipo" titulo="No hay usuarios con esos filtros">
            <p>Cambia los filtros o crea un usuario nuevo.</p>
        </x-vacio>
    @else
        <table class="tabla">
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th>Usuario</th>
                    <th>Rol</th>
                    <th>Restaurante</th>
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
                        <td data-label="Restaurante"><span>{{ $usuario->restaurante?->nombre ?? '—' }}</span></td>
                        <td data-label="Estado"><x-estado :activo="$usuario->activo" /></td>
                        <td class="tabla-acciones">
                            <div class="acciones">
                                <x-boton-editar :href="route('admin.usuarios.edit', $usuario)" :nombre="$usuario->name" />
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{ $usuarios->links('components.paginacion') }}
    @endif
</x-layouts.app>
