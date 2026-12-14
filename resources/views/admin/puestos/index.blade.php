<x-layouts.app titulo="Puestos">
    <x-admin.encabezado titulo="Puestos" :subtitulo="$evento?->nombre">
        @if ($evento)
            <x-boton-nuevo :href="route('admin.puestos.create')">Nuevo puesto</x-boton-nuevo>
        @endif
    </x-admin.encabezado>

    @if (! $evento)
        <x-sin-evento />
    @elseif ($puestos->isEmpty())
        <x-vacio icono="puesto" titulo="Este evento no tiene puestos">
            <p>Crea los puntos donde se entregarán los productos.</p>
        </x-vacio>
    @else
        <table class="tabla">
            <thead>
                <tr>
                    <th>Puesto</th>
                    <th>Ubicación</th>
                    <th>Productos</th>
                    <th>Personas</th>
                    <th>Estado</th>
                    <th><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($puestos as $puesto)
                    <tr>
                        <td class="tabla-titulo">{{ $puesto->nombre }}</td>
                        <td data-label="Ubicación"><span>{{ $puesto->ubicacion ?: '—' }}</span></td>
                        <td data-label="Productos"><span>{{ $puesto->productos_count }}</span></td>
                        <td data-label="Personas"><span>{{ $puesto->usuarios_count }}</span></td>
                        <td data-label="Estado"><x-estado :activo="$puesto->activo" /></td>
                        <td class="tabla-acciones">
                            <div class="acciones">
                                <x-boton-editar :href="route('admin.puestos.edit', $puesto)" :nombre="$puesto->nombre" />
                                <x-boton-eliminar :accion="route('admin.puestos.destroy', $puesto)" :nombre="$puesto->nombre" />
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-layouts.app>
