{{-- Importe en dólares con su equivalente en bolívares. --}}
@props(['centavos', 'cierre'])

<span {{ $attributes->class('block tabular-nums') }}>
    <span class="block font-extrabold whitespace-nowrap">{{ \App\Support\Dinero::dolares($centavos) }}</span>
    <span class="block text-sm font-bold whitespace-nowrap text-emerald-800">{{ \App\Support\Dinero::bolivares($cierre->enBolivares($centavos)) }}</span>
</span>
