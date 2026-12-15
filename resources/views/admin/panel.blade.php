<x-layouts.app titulo="Panel">
    <x-encabezado titulo="Panel" :subtitulo="'Periodo '.$periodo->codigo.' · '.($periodo->estaCerrado() ? 'Cerrado' : 'Abierto')" />

    @if ($sinCorreoGerente)
        <p class="rounded-2xl border-2 border-amber-300 bg-amber-50 px-4 py-3 font-bold text-amber-950">
            Falta el correo del gerente: sin él no llegan los reportes de cierre.
            <a href="{{ route('admin.hotel.edit') }}" class="underline">Completar en Hotel</a>
        </p>
    @endif

    <div class="grid gap-3 sm:grid-cols-3">
        @foreach ([
            ['Restaurantes activos', $restaurantes, 'admin.restaurantes.index'],
            ['Comidas a la venta', $comidas, 'admin.comidas.index'],
            ['Usuarios activos', $usuarios, 'admin.usuarios.index'],
        ] as [$texto, $cantidad, $ruta])
            <a href="{{ route($ruta) }}" class="panel block hover:border-marca">
                <span class="block text-sm font-bold text-stone-600">{{ $texto }}</span>
                <span class="block text-3xl font-extrabold">{{ $cantidad }}</span>
            </a>
        @endforeach
    </div>

    <p class="text-sm font-semibold text-stone-600">Los indicadores de tarjetas y entregas llegan en la fase 3.3.</p>
</x-layouts.app>
