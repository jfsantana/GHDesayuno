<div class="panel">
    <span class="block text-sm font-bold text-stone-600">{{ $titulo }}</span>
    <span class="block text-2xl font-extrabold tabular-nums">{{ $valor }}</span>
    @isset($detalle) <span class="block text-sm font-bold tabular-nums text-emerald-800">{{ $detalle }}</span> @endisset
</div>
