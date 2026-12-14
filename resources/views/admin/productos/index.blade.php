@php $filtrado = $buscar !== '' || $categoria !== ''; @endphp

<x-layouts.app titulo="Productos">
    <x-admin.encabezado titulo="Productos" :subtitulo="$evento?->nombre">
        <div class="grid grid-cols-1 gap-2 sm:flex">
            @if ($hayPuestos)
                <x-boton-nuevo :href="route('admin.productos.create')">Nuevo producto</x-boton-nuevo>
            @endif
            <a href="{{ route('admin.categorias.index') }}" class="btn btn-secundario">Categorías</a>
        </div>
    </x-admin.encabezado>

    @if (! $evento)
        <x-sin-evento />
    @elseif (! $hayPuestos)
        <x-vacio icono="puesto" titulo="Primero crea un puesto">
            <p>Cada producto se retira en un puesto.</p>
            <a href="{{ route('admin.puestos.create') }}" class="btn btn-primario">Crear puesto</a>
        </x-vacio>
    @elseif (! $total)
        <x-vacio icono="producto" titulo="Este evento no tiene productos">
            <p>Agrega lo que se venderá en la caja.</p>
        </x-vacio>
    @else
        @if ($categorias->isEmpty())
            <p class="rounded-2xl border-2 border-amber-500 bg-amber-100 p-4 font-bold text-amber-950">
                Crea <a href="{{ route('admin.categorias.index') }}" class="underline">categorías</a> para clasificar tus productos y filtrarlos en la caja.
            </p>
        @elseif ($sinCategoria && $categoria !== 'sin')
            <a href="{{ route('admin.productos.index', ['categoria' => 'sin']) }}" class="flex min-h-12 items-center rounded-2xl border-2 border-amber-500 bg-amber-100 px-4 py-2 font-bold text-amber-950">
                <span>{{ $sinCategoria === 1 ? 'Hay 1 producto' : "Hay {$sinCategoria} productos" }} sin categoría. <span class="underline">Verlos</span></span>
            </a>
        @endif

        <form method="GET" action="{{ route('admin.productos.index') }}" role="search" class="panel grid gap-3 p-4! sm:grid-cols-[1fr_1fr_auto]">
            <div>
                <label for="buscar" class="sr-only">Buscar por nombre</label>
                <input id="buscar" name="buscar" type="search" value="{{ $buscar }}" class="campo" placeholder="Buscar por nombre" maxlength="100" enterkeyhint="search">
            </div>
            <div>
                <label for="categoria" class="sr-only">Categoría</label>
                <select id="categoria" name="categoria" class="campo">
                    <option value="">Todas las categorías</option>
                    @foreach ($categorias as $opcion)
                        <option value="{{ $opcion->id }}" @selected($categoria === (string) $opcion->id)>{{ $opcion->nombre }}</option>
                    @endforeach
                    <option value="sin" @selected($categoria === 'sin')>Sin categoría</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn btn-primario min-h-14 flex-1">Filtrar</button>
                @if ($filtrado)
                    <a href="{{ route('admin.productos.index') }}" class="btn btn-secundario min-h-14">Limpiar</a>
                @endif
            </div>
        </form>

        <p class="text-sm font-bold text-stone-600" role="status">
            @if ($productos->total())
                Mostrando {{ $productos->firstItem() }}–{{ $productos->lastItem() }} de {{ $productos->total() }} {{ $productos->total() === 1 ? 'producto' : 'productos' }}
            @else
                Ningún producto coincide con el filtro.
            @endif
        </p>

        @if ($productos->total())
            <table class="tabla">
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th>Se retira en</th>
                        <th>Precio</th>
                        <th>Estado</th>
                        <th><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($productos as $producto)
                        <tr>
                            <td class="tabla-titulo">
                                <span class="min-w-0">
                                    <span class="block wrap-break-word">{{ $producto->nombre }}</span>
                                    <span @class(['mt-1 inline-block rounded-full px-3 py-0.5 text-xs font-extrabold', 'bg-acento text-acento-contraste' => $producto->categoria, 'bg-stone-200 text-stone-700' => ! $producto->categoria])>
                                        {{ $producto->categoria?->nombre ?? 'Sin categoría' }}
                                    </span>
                                </span>
                            </td>
                            <td data-label="Se retira en"><span>{{ $producto->puesto->nombre }}</span></td>
                            <td data-label="Precio"><span class="text-lg font-extrabold whitespace-nowrap">$ {{ number_format((float) $producto->precio, 2, ',', '.') }}</span></td>
                            <td data-label="Estado"><x-estado :activo="$producto->activo" /></td>
                            <td class="tabla-acciones">
                                <div class="acciones">
                                    <x-boton-editar :href="route('admin.productos.edit', $producto)" :nombre="$producto->nombre" />
                                    <x-boton-eliminar :accion="route('admin.productos.destroy', $producto)" :nombre="$producto->nombre" />
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            {{ $productos->links('components.paginacion') }}
        @endif
    @endif
</x-layouts.app>
