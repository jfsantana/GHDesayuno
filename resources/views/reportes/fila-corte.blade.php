@php $parametros = array_filter([$corte->periodo_id, $corte->tipo, $corte->restaurante_id]); @endphp
<article class="panel flex flex-wrap items-center justify-between gap-3">
    <div>
        <p class="font-extrabold">{{ \App\Support\Reportes\Reporte::titulo($corte->tipo) }}</p>
        <p class="text-sm font-semibold text-stone-600">
            {{ $corte->desayunos }} desayuno(s)
            @if ($corte->tipo !== \App\Models\CorteReporte::HOTEL_CANTIDADES)
                · USD {{ \App\Support\Reportes\Reporte::dinero($corte->total_usd) }} · Bs {{ \App\Support\Reportes\Reporte::dinero($corte->total_bs) }}
            @endif
        </p>
    </div>
    <div class="flex gap-2">
        <a href="{{ route($prefijo.'.reportes.ver', $parametros) }}" class="btn btn-secundario px-4">Ver</a>
        <a href="{{ route($prefijo.'.reportes.pdf', $parametros) }}" class="btn btn-primario px-4">Descargar PDF</a>
    </div>
</article>
