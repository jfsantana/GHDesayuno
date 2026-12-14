<x-layouts.app titulo="Iglesias">
    <x-admin.encabezado titulo="Iglesias" subtitulo="Elige cuál administrar o edita sus datos.">
        <x-boton-nuevo :href="route('admin.empresas.create')">Nueva iglesia</x-boton-nuevo>
    </x-admin.encabezado>

    @if ($empresas->isEmpty())
        <x-vacio icono="iglesia" titulo="Todavía no hay iglesias">
            <p>Crea la primera para empezar.</p>
        </x-vacio>
    @else
        <table class="tabla">
            <thead>
                <tr>
                    <th>Iglesia</th>
                    <th>Eventos</th>
                    <th>Equipo</th>
                    <th>Estado</th>
                    <th><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($empresas as $empresa)
                    @php $administrando = $elegida?->is($empresa); @endphp
                    <tr>
                        <td class="tabla-titulo">
                            <span class="flex min-w-0 items-center gap-3">
                                <x-logo-empresa :marca="\App\Support\Marca::de($empresa)" class="size-12 text-base" />
                                <span class="min-w-0">
                                    <span class="block wrap-break-word">{{ $empresa->nombre }}</span>
                                    <span class="block text-sm font-semibold text-stone-500">{{ $empresa->slug }}</span>
                                </span>
                            </span>
                        </td>
                        <td data-label="Eventos"><span>{{ $empresa->eventos_count }}</span></td>
                        <td data-label="Equipo"><span>{{ $empresa->usuarios_count }}</span></td>
                        <td data-label="Estado"><x-estado :activo="$empresa->activo" si="Activa" no="Inactiva" /></td>
                        <td class="tabla-acciones">
                            <div class="acciones">
                                @if ($administrando)
                                    <span class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-emerald-100 px-4 font-extrabold text-emerald-900">
                                        <x-icono nombre="ok" class="size-5" /> Administrando
                                    </span>
                                @else
                                    <form method="POST" action="{{ route('admin.empresas.seleccionar', $empresa) }}" class="flex">
                                        @csrf
                                        <button type="submit" class="btn btn-primario w-full px-4">Administrar</button>
                                    </form>
                                @endif
                                <x-boton-editar :href="route('admin.empresas.edit', $empresa)" :nombre="$empresa->nombre" />
                                @if (! $empresa->eventos_count && ! $empresa->usuarios_count)
                                    <x-boton-eliminar :accion="route('admin.empresas.destroy', $empresa)" :nombre="$empresa->nombre" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-layouts.app>
