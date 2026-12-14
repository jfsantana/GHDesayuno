<x-layouts.app titulo="Categorías">
    <x-admin.encabezado titulo="Categorías" subtitulo="Tipos de producto. La caja filtra por ellas, en este orden.">
        <a href="{{ route('admin.productos.index') }}" class="btn btn-secundario">Volver a productos</a>
    </x-admin.encabezado>

    <form method="POST" action="{{ route('admin.categorias.store') }}" class="panel max-w-2xl">
        @csrf
        <x-campo nombre="nombre" etiqueta="Nueva categoría">
            <div class="flex gap-2">
                <input id="nombre" name="nombre" type="text" value="{{ old('nombre') }}" class="campo min-w-0 flex-1"
                       placeholder="Ej. Comidas" maxlength="60" required @error('nombre') aria-invalid="true" @enderror>
                <button type="submit" class="btn btn-primario min-h-14">Agregar</button>
            </div>
        </x-campo>
    </form>

    @if ($categorias->isEmpty())
        <x-vacio icono="producto" titulo="Todavía no hay categorías">
            <p>Escribe la primera arriba, o empieza con estas: {{ implode(', ', \App\Models\Categoria::SUGERIDAS) }}.</p>
            <form method="POST" action="{{ route('admin.categorias.sugeridas') }}">
                @csrf
                <button type="submit" class="btn btn-primario">Crear las sugeridas</button>
            </form>
        </x-vacio>
    @else
        <table class="tabla">
            <thead>
                <tr>
                    <th>Categoría</th>
                    <th>Productos</th>
                    <th>Orden</th>
                    <th><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($categorias as $categoria)
                    <tr>
                        <td class="tabla-titulo">{{ $categoria->nombre }}</td>
                        <td data-label="Productos"><span>{{ $categoria->productos_count }}</span></td>
                        <td data-label="Orden">
                            <span class="flex justify-end gap-2 lg:justify-start">
                                @foreach (['arriba' => ['↑', 'Subir', $loop->first], 'abajo' => ['↓', 'Bajar', $loop->last]] as $direccion => [$flecha, $verbo, $tope])
                                    <form method="POST" action="{{ route('admin.categorias.mover', [$categoria, $direccion]) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-secundario size-12 px-0 text-2xl" aria-label="{{ $verbo }} {{ $categoria->nombre }}" @disabled($tope)>{{ $flecha }}</button>
                                    </form>
                                @endforeach
                            </span>
                        </td>
                        <td class="tabla-acciones">
                            <div class="acciones">
                                <x-boton-editar :href="route('admin.categorias.edit', $categoria)" :nombre="$categoria->nombre" />
                                @unless ($categoria->productos_count)
                                    <x-boton-eliminar :accion="route('admin.categorias.destroy', $categoria)" :nombre="$categoria->nombre" />
                                @endunless
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-layouts.app>
