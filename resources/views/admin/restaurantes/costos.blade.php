<x-layouts.app titulo="Costos del restaurante">
    <x-encabezado :titulo="'Costos de '.$restaurante->nombre" subtitulo="Lo que se le paga a este restaurante por cada comida entregada. Vacío: usa el costo base." />

    @if ($comidas->isEmpty())
        <x-vacio icono="producto" titulo="No hay comidas a la venta">
            <a href="{{ route('admin.comidas.create') }}" class="btn btn-primario px-6">Crear una comida</a>
        </x-vacio>
    @else
        <form method="POST" action="{{ route('admin.restaurantes.costos.guardar', $restaurante) }}" class="space-y-4">
            @csrf
            @method('PUT')
            <input type="hidden" name="page" value="{{ $comidas->currentPage() }}">

            <table class="tabla">
                <thead>
                    <tr>
                        <th>Comida</th>
                        <th>Precio de venta</th>
                        <th>Costo base</th>
                        <th>Costo de este restaurante (USD)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($comidas as $comida)
                        @php $campo = 'costos.'.$comida->codigo; @endphp
                        <tr>
                            <td class="tabla-titulo">{{ $comida->nombre }} <span class="text-sm font-semibold text-stone-500">{{ $comida->codigo }}</span></td>
                            <td data-label="Precio de venta"><span>{{ $comida->precio_venta_usd }}</span></td>
                            <td data-label="Costo base"><span>{{ $comida->costo_base_usd }}</span></td>
                            <td data-label="Costo propio">
                                <label for="costo-{{ $comida->codigo }}" class="sr-only">Costo de {{ $comida->nombre }}</label>
                                <input id="costo-{{ $comida->codigo }}" name="costos[{{ $comida->codigo }}]" inputmode="decimal" maxlength="12"
                                       value="{{ old($campo, $propios->get($comida->codigo)?->costo_usd) }}"
                                       placeholder="{{ $comida->costo_base_usd }}" class="campo" @error($campo) aria-invalid="true" @enderror>
                                @error($campo)
                                    <p class="mt-1 text-sm font-bold text-red-700">{{ $message }}</p>
                                @enderror
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <x-acciones-formulario :cancelar="route('admin.restaurantes.index')" texto="Guardar esta página" />
        </form>

        {{ $comidas->links('components.paginacion') }}
    @endif
</x-layouts.app>
