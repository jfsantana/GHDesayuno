{{-- Tipos de comida con su horario (Fase 4.8). --}}
<x-layouts.app titulo="Tipos de comida">
    <x-encabezado titulo="Tipos de comida" subtitulo="Cada tipo con su horario, el mismo todos los días. La caja solo entrega cada comida en su horario; si dos horarios se cruzan, muestra las dos y el cajero le pregunta al huésped.">
        <x-boton-nuevo :href="route('admin.tipos-comida.create')">Nuevo tipo</x-boton-nuevo>
    </x-encabezado>

    <table class="tabla">
        <thead>
            <tr><th>Tipo</th><th>Horario</th><th>Letra</th><th>Viene del régimen</th><th>Comidas a la venta</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr>
        </thead>
        <tbody>
            @foreach ($tipos as $tipo)
                <tr>
                    <td class="tabla-titulo">{{ $tipo->nombre }} <span class="font-mono text-xs text-stone-500">{{ $tipo->codigo }}</span></td>
                    <td data-label="Horario"><span>{{ $tipo->textoHorario() }}</span></td>
                    <td data-label="Letra"><span class="font-mono">{{ $tipo->letra }}</span></td>
                    <td data-label="Viene del régimen"><span>{{ $tipo->regimen ? 'Sí ('.mb_strtolower($tipo->regimen).')' : 'No: solo por consumos' }}</span></td>
                    <td data-label="Comidas a la venta"><span>{{ $comidas[$tipo->codigo] ?? 0 }}</span></td>
                    <td data-label="Estado"><x-estado :activo="$tipo->activo" /></td>
                    <td class="tabla-acciones">
                        <div class="acciones">
                            <x-boton-editar :href="route('admin.tipos-comida.edit', $tipo)" :nombre="$tipo->nombre" />
                            @unless ($tipo->esBase() || in_array($tipo->codigo, $enUso, true))
                                <x-boton-eliminar :accion="route('admin.tipos-comida.destroy', $tipo)" :nombre="$tipo->nombre" />
                            @endunless
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="panel text-sm font-semibold text-stone-700">
        El régimen del ICG solo marca desayuno, almuerzo y cena. Un tipo nuevo (por ejemplo, merienda) no viene del régimen:
        solo llega cuando el hotel carga en la reserva un artículo de consumo que sea de una comida de ese tipo.
        Un tipo que ya tiene comidas, desayunos o entregas no se borra: se desactiva. Solo se puede eliminar uno que nunca se usó (el desayuno no se elimina).
    </p>
</x-layouts.app>
