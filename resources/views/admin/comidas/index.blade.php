<x-layouts.app titulo="Comidas">
    <x-encabezado titulo="Comidas" subtitulo="Lo que se vende en recepción y se entrega en los restaurantes.">
        <x-boton-nuevo :href="route('admin.comidas.create')">Nueva comida</x-boton-nuevo>
    </x-encabezado>

    <form method="GET" action="{{ route('admin.comidas.index') }}" class="panel grid gap-3 sm:grid-cols-4 sm:items-end">
        <div class="sm:col-span-2">
            <label for="buscar" class="etiqueta">Buscar</label>
            <input id="buscar" name="buscar" type="search" value="{{ $filtros['buscar'] ?? '' }}" class="campo" placeholder="Nombre o código" maxlength="100">
        </div>
        <div>
            <label for="filtro-tipo" class="etiqueta">Tipo</label>
            <select id="filtro-tipo" name="tipo" class="campo">
                <option value="">Todos</option>
                @foreach (\App\Models\Producto::tipos() as $tipo)
                    <option value="{{ $tipo }}" @selected(($filtros['tipo'] ?? null) === $tipo)>{{ ucfirst(strtolower($tipo)) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filtro-estado" class="etiqueta">Estado</label>
            <select id="filtro-estado" name="estado" class="campo">
                <option value="">Todos</option>
                <option value="activo" @selected(($filtros['estado'] ?? null) === 'activo')>A la venta</option>
                <option value="inactivo" @selected(($filtros['estado'] ?? null) === 'inactivo')>Inactivas</option>
            </select>
        </div>
        <div class="flex gap-2 sm:col-span-4 sm:justify-end">
            <a href="{{ route('admin.comidas.index') }}" class="btn btn-secundario px-4">Limpiar</a>
            <button type="submit" class="btn btn-primario px-6">Filtrar</button>
        </div>
    </form>

    @if ($comidas->isEmpty())
        <x-vacio icono="producto" titulo="No hay comidas con esos filtros">
            <p>Cambia los filtros o crea una comida nueva.</p>
        </x-vacio>
    @else
        <table class="tabla">
            <thead>
                <tr>
                    <th>Comida</th>
                    <th>Código</th>
                    <th>Artículo del ICG</th>
                    <th>Tipo</th>
                    <th>Precio de venta (USD)</th>
                    <th>Costo base (USD)</th>
                    <th>Versión</th>
                    <th>Estado</th>
                    <th><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($comidas as $comida)
                    <tr>
                        <td class="tabla-titulo">{{ $comida->nombre }}</td>
                        <td data-label="Código"><span class="font-mono">{{ $comida->codigo }}</span></td>
                        <td data-label="Artículo del ICG"><span>{{ $comida->codigo_icg ? $comida->codigo_icg.' · '.($comida->descripcion_icg ?? '') : 'Falta' }}</span></td>
                        <td data-label="Tipo"><span>{{ ucfirst(strtolower($comida->tipo)) }}</span></td>
                        <td data-label="Precio de venta"><span>{{ $comida->precio_venta_usd }}</span></td>
                        <td data-label="Costo base"><span>{{ $comida->costo_base_usd }}</span></td>
                        <td data-label="Versión"><span>{{ $comida->version }}</span></td>
                        <td data-label="Estado"><x-estado :activo="$comida->activo" si="A la venta" no="Inactiva" /></td>
                        <td class="tabla-acciones">
                            <div class="acciones">
                                <x-boton-editar :href="route('admin.comidas.edit', $comida)" :nombre="$comida->nombre" />
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{ $comidas->links('components.paginacion') }}
    @endif
</x-layouts.app>
