<x-layouts.app titulo="Restaurantes">
    <x-encabezado titulo="Restaurantes" subtitulo="Dónde los huéspedes canjean sus comidas.">
        <x-boton-nuevo :href="route('admin.restaurantes.create')">Nuevo restaurante</x-boton-nuevo>
    </x-encabezado>

    <form method="GET" action="{{ route('admin.restaurantes.index') }}" class="panel grid gap-3 sm:grid-cols-3 sm:items-end">
        <div class="sm:col-span-2">
            <label for="buscar" class="etiqueta">Buscar</label>
            <input id="buscar" name="buscar" type="search" value="{{ $filtros['buscar'] ?? '' }}" class="campo" placeholder="Nombre, empresa o RIF" maxlength="100">
        </div>
        <div>
            <label for="filtro-estado" class="etiqueta">Estado</label>
            <select id="filtro-estado" name="estado" class="campo">
                <option value="">Todos</option>
                <option value="activo" @selected(($filtros['estado'] ?? null) === 'activo')>Activos</option>
                <option value="inactivo" @selected(($filtros['estado'] ?? null) === 'inactivo')>Inactivos</option>
            </select>
        </div>
        <div class="flex gap-2 sm:col-span-3 sm:justify-end">
            <a href="{{ route('admin.restaurantes.index') }}" class="btn btn-secundario px-4">Limpiar</a>
            <button type="submit" class="btn btn-primario px-6">Filtrar</button>
        </div>
    </form>

    @if ($restaurantes->isEmpty())
        <x-vacio icono="puesto" titulo="No hay restaurantes con esos filtros">
            <p>Cambia los filtros o crea un restaurante nuevo.</p>
        </x-vacio>
    @else
        <table class="tabla">
            <thead>
                <tr>
                    <th>Restaurante</th>
                    <th>Empresa</th>
                    <th>RIF</th>
                    <th>Correo</th>
                    <th>Usuarios</th>
                    <th>Estado</th>
                    <th><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($restaurantes as $restaurante)
                    <tr>
                        <td class="tabla-titulo">{{ $restaurante->nombre }}</td>
                        <td data-label="Empresa"><span>{{ $restaurante->empresa }}</span></td>
                        <td data-label="RIF"><span>{{ $restaurante->rif }}</span></td>
                        <td data-label="Correo"><span class="break-all">{{ $restaurante->email }}</span></td>
                        <td data-label="Usuarios"><span>{{ $restaurante->usuarios_count }}</span></td>
                        <td data-label="Estado"><x-estado :activo="$restaurante->activo" /></td>
                        <td class="tabla-acciones">
                            <div class="acciones">
                                <a href="{{ route('admin.restaurantes.costos', $restaurante) }}" class="btn btn-secundario px-4">
                                    Costos<span class="sr-only"> de {{ $restaurante->nombre }}</span>
                                </a>
                                <x-boton-editar :href="route('admin.restaurantes.edit', $restaurante)" :nombre="$restaurante->nombre" />
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{ $restaurantes->links('components.paginacion') }}
    @endif
</x-layouts.app>
