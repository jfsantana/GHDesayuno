<x-layouts.app titulo="Eventos">
    <x-admin.encabezado titulo="Eventos" subtitulo="Caja y puestos trabajan solo con el evento activo.">
        <x-boton-nuevo :href="route('admin.eventos.create')">Nuevo evento</x-boton-nuevo>
    </x-admin.encabezado>

    @if ($eventos->isEmpty())
        <x-vacio icono="evento" titulo="Todavía no hay eventos">
            <p>Crea tu primera actividad: un bazar, una verbena o una tómbola.</p>
        </x-vacio>
    @else
        @if (! $eventos->contains('activo', true))
            <p class="rounded-2xl border-2 border-amber-500 bg-amber-100 p-4 font-bold text-amber-950">
                No hay un evento activo. Pulsa «Activar» en el que vayas a usar.
            </p>
        @endif

        <table class="tabla">
            <thead>
                <tr>
                    <th>Evento</th>
                    <th>Fecha</th>
                    <th>Tasa</th>
                    <th>Puestos / productos</th>
                    <th>Estado</th>
                    <th><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($eventos as $evento)
                    <tr @class(['border-emerald-600! border-2!' => $evento->activo])>
                        <td class="tabla-titulo">{{ $evento->nombre }}</td>
                        <td data-label="Fecha">
                            <span>
                                {{ $evento->fecha_evento->format('d/m/Y') }}
                                @if ($evento->fecha_vencimiento)
                                    <span @class(['block text-sm', 'font-extrabold text-red-700' => $evento->estaVencido(), 'font-semibold text-stone-600' => ! $evento->estaVencido()])>
                                        {{ $evento->estaVencido() ? 'Venció' : 'Vence' }}: {{ $evento->fecha_vencimiento->format('d/m/Y H:i') }}
                                    </span>
                                @endif
                            </span>
                        </td>
                        <td data-label="Tasa"><span>{{ $evento->tasa_cambio > 1 || $evento->tasa_cambio < 1 ? number_format((float) $evento->tasa_cambio, 2, ',', '.') : 'Sin conversión' }}</span></td>
                        <td data-label="Puestos / productos"><span>{{ $evento->puestos_count }} / {{ $evento->productos_count }}</span></td>
                        <td data-label="Estado">
                            <span class="flex flex-wrap justify-end gap-1 lg:justify-start">
                                <x-estado :activo="$evento->activo" si="Evento activo" />
                                @if ($evento->estaVencido())
                                    <span class="inline-block rounded-full bg-red-700 px-3 py-1 text-sm font-extrabold text-white">Vencido</span>
                                @endif
                            </span>
                        </td>
                        <td class="tabla-acciones">
                            <div class="acciones">
                                @if ($evento->activo)
                                    <form method="POST" action="{{ route('admin.eventos.desactivar', $evento) }}" class="flex"
                                          data-confirmar="¿Desactivar «{{ $evento->nombre }}»? Caja y puestos se quedarán sin evento.">
                                        @csrf
                                        <button type="submit" class="btn btn-secundario w-full px-4">Desactivar</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('admin.eventos.activar', $evento) }}" class="flex"
                                          data-confirmar="¿Activar «{{ $evento->nombre }}»? Caja y puestos pasarán a trabajar con este evento.">
                                        @csrf
                                        <button type="submit" class="btn btn-primario w-full px-4">Activar</button>
                                    </form>
                                @endif
                                <x-boton-editar :href="route('admin.eventos.edit', $evento)" :nombre="$evento->nombre" />
                                @if (! $evento->activo && ! $evento->puestos_count && ! $evento->productos_count && ! $evento->tarjetas_count)
                                    <x-boton-eliminar :accion="route('admin.eventos.destroy', $evento)" :nombre="$evento->nombre" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-layouts.app>
