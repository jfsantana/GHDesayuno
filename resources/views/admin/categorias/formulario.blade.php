<x-layouts.app titulo="Editar categoría">
    <x-admin.encabezado titulo="Editar categoría" />

    <form method="POST" action="{{ route('admin.categorias.update', $categoria) }}" class="panel max-w-2xl space-y-5">
        @csrf
        @method('PUT')

        <x-entrada nombre="nombre" etiqueta="Nombre" :valor="$categoria->nombre" maxlength="60" required />

        <x-acciones-formulario :cancelar="route('admin.categorias.index')" />
    </form>
</x-layouts.app>
