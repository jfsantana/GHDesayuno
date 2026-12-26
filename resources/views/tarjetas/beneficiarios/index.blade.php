{{-- Beneficiarios de tickets manuales (V0.1 R25). No se borran: se desactivan. --}}
@php use App\Models\Beneficiario; @endphp
<x-layouts.app titulo="Beneficiarios">
    <x-encabezado titulo="Beneficiarios" :subtitulo="count($tipos) > 1 ? 'Trabajadores (personal interno) y externos (cortesía y contingencia)' : 'Externos (cortesía y contingencia)'">
        <x-boton-nuevo :href="route($ruta.'.beneficiarios.create')">Nuevo beneficiario</x-boton-nuevo>
    </x-encabezado>

    <form method="GET" action="{{ route($ruta.'.beneficiarios.index') }}" class="panel grid gap-3 sm:grid-cols-3 sm:items-end">
        <div>
            <label for="filtro-tipo" class="etiqueta">Tipo</label>
            <select id="filtro-tipo" name="tipo" class="campo">
                <option value="">Todos</option>
                @foreach ($tipos as $valor => $texto)
                    <option value="{{ $valor }}" @selected(($filtros['tipo'] ?? null) === $valor)>{{ $texto }}</option>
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
        <div class="flex gap-2 sm:justify-end">
            <a href="{{ route($ruta.'.beneficiarios.index') }}" class="btn btn-secundario px-4">Limpiar</a>
            <button type="submit" class="btn btn-primario px-6">Filtrar</button>
        </div>
    </form>

    @if ($beneficiarios->isEmpty())
        <x-vacio icono="equipo" titulo="No hay beneficiarios con esos filtros">
            <p>Crea uno nuevo o cambia los filtros.</p>
        </x-vacio>
    @else
        <table class="tabla">
            <thead><tr><th>Nombre</th><th>Tipo</th><th>Documento</th><th>Contacto</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
            <tbody>
                @foreach ($beneficiarios as $b)
                    <tr>
                        <td class="tabla-titulo">{{ $b->nombre }}</td>
                        <td data-label="Tipo"><span>{{ Beneficiario::TIPOS[$b->tipo] }}</span></td>
                        <td data-label="Documento"><span>{{ $b->documento ?? '—' }}</span></td>
                        <td data-label="Contacto"><span>{{ $b->correoEnmascarado() ?? 'sin correo' }} · {{ $b->telefonoEnmascarado() ?? 'sin teléfono' }}</span></td>
                        <td data-label="Estado"><span><x-estado :activo="$b->activo" si="Activo" no="Inactivo" /></span></td>
                        <td><x-boton-editar :href="route($ruta.'.beneficiarios.edit', $b)" :nombre="$b->nombre" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        {{ $beneficiarios->links('components.paginacion') }}
    @endif
</x-layouts.app>
