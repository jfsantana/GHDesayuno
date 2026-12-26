@php $nueva = ! $comida->exists; @endphp

<x-layouts.app :titulo="$nueva ? 'Nueva comida' : 'Editar comida'">
    <x-encabezado :titulo="$nueva ? 'Nueva comida' : 'Editar comida'"
                  :subtitulo="$nueva ? null : 'Código '.$comida->codigo.' · versión '.$comida->version" />

    <form method="POST" action="{{ $nueva ? route('admin.comidas.store') : route('admin.comidas.update', $comida) }}" class="panel max-w-2xl space-y-5">
        @csrf
        @unless ($nueva)
            @method('PUT')
        @endunless

        @if ($nueva)
            <x-entrada nombre="codigo" etiqueta="Código interno" maxlength="20" required autocapitalize="characters"
                       ayuda="No se puede cambiar después. Ej. DES-AME" />
        @endif

        <x-entrada nombre="nombre" etiqueta="Nombre" :valor="$comida->nombre" maxlength="120" required />

        {{-- Artículo del ICG (Fase 4.7): se busca por nombre o código y se elige de la lista; no se inventa. --}}
        <div data-articulo-icg data-url="{{ route('admin.comidas.articulos') }}">
            <x-entrada nombre="codigo_icg" etiqueta="Artículo del ICG" :valor="$comida->codigo_icg" maxlength="9" inputmode="search" required
                       list="articulos-icg" autocomplete="off" placeholder="Escribe parte del nombre o del código. Ej. desayuno"
                       ayuda="Elige el artículo del ICG con el que se carga esta comida: el régimen (Ej. 2660 Desayuno Inc) o el consumo (Ej. 2173 DESAYUNO). Cada artículo va en una sola comida." />
            <datalist id="articulos-icg"></datalist>
            <p class="mt-1 text-sm font-bold text-stone-700" data-articulo-elegido aria-live="polite">{{ $comida->codigo_icg ? 'En el ICG: '.$comida->codigo_icg.' · '.($comida->descripcion_icg ?? 'sin descripción') : '' }}</p>
        </div>

        <x-campo nombre="tipo" etiqueta="Tipo">
            <select id="tipo" name="tipo" class="campo" required>
                @foreach (\App\Models\Producto::tipos() as $tipo)
                    <option value="{{ $tipo }}" @selected(old('tipo', $comida->tipo) === $tipo)>{{ ucfirst(strtolower($tipo)) }}</option>
                @endforeach
            </select>
        </x-campo>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-entrada nombre="precio_venta_usd" etiqueta="Precio de venta (USD)" :valor="$comida->precio_venta_usd" inputmode="decimal" maxlength="9" required
                       ayuda="Lo que paga el huésped." />
            <x-entrada nombre="costo_base_usd" etiqueta="Costo base (USD)" :valor="$comida->costo_base_usd" inputmode="decimal" maxlength="9" required
                       ayuda="Lo que se le paga al restaurante si no tiene costo propio." />
        </div>

        @unless ($nueva)
            <p class="rounded-xl bg-stone-100 px-4 py-3 text-sm font-semibold text-stone-700">
                Si cambias el precio de venta o el costo base se crea una versión nueva. Las tarjetas ya vendidas conservan el precio anterior.
            </p>
        @endunless

        <x-interruptor nombre="activo" etiqueta="A la venta" :marcado="$comida->activo" ayuda="Si la desactivas, recepción ya no la puede vender." />

        <x-acciones-formulario :cancelar="route('admin.comidas.index')" />
    </form>
</x-layouts.app>
