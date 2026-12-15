{{-- Auditoría de consulta (DECISIONES §2.24): paginada en el servidor, con filtro por acción. --}}
<x-layouts.app titulo="Auditoría">
    <x-encabezado titulo="Auditoría" subtitulo="Solo consulta. Nadie puede cambiar ni borrar estos registros." />

    <form method="GET" class="flex flex-wrap items-end gap-2">
        <div>
            <label for="accion" class="etiqueta">Acción</label>
            <select id="accion" name="accion" class="campo" onchange="this.form.submit()">
                <option value="">Todas</option>
                @foreach ($acciones as $a)
                    <option value="{{ $a }}" @selected($a === $accion)>{{ $a }}</option>
                @endforeach
            </select>
        </div>
        <noscript><button type="submit" class="btn btn-secundario px-4">Filtrar</button></noscript>
    </form>

    @if ($registros->isEmpty())
        <p class="panel text-stone-600">Sin registros.</p>
    @else
        <table class="tabla">
            <thead><tr><th>Momento</th><th>Acción</th><th>Usuario</th><th>Sobre</th><th>IP</th></tr></thead>
            <tbody>
                @foreach ($registros as $r)
                    <tr>
                        <td class="tabla-titulo">{{ $r->momento->format('d/m/Y H:i:s') }}</td>
                        <td data-label="Acción"><span class="font-mono text-sm">{{ $r->accion }}</span></td>
                        <td data-label="Usuario"><span>{{ $r->usuario?->name ?? 'Sistema' }}</span></td>
                        <td data-label="Sobre"><span>{{ $r->entidad }}{{ $r->entidad_id ? ' #'.$r->entidad_id : '' }}</span></td>
                        <td data-label="IP"><span>{{ $r->ip ?? '—' }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        {{ $registros->links('components.paginacion') }}
    @endif
</x-layouts.app>
