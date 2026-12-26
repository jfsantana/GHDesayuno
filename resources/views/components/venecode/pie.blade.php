@props(['compacto' => false])

{{-- Pie discreto de VeneCode para el acceso y las pantallas del equipo. El compacto va al pie del menú lateral. --}}
<footer {{ $attributes->class('text-center') }}>
    @if ($compacto)
        <a href="https://venecode.com" target="_blank" rel="noopener noreferrer"
           class="block rounded-lg px-1 py-1 text-xs leading-snug font-semibold text-stone-500 hover:text-stone-800">
            Desarrollado por <strong class="font-extrabold text-stone-800">VeneCode</strong><br>Transformamos ideas en código
        </a>
        <p class="text-xs leading-snug text-stone-500">© {{ now()->year }} GH Hoteles. Todos los derechos reservados.</p>
        <p class="text-xs leading-snug text-stone-400" data-version>Desayunos GH · {{ \App\Support\Version::actual() }}</p>
    @else
        <a href="https://venecode.com" target="_blank" rel="noopener noreferrer"
           class="inline-block min-h-12 rounded-lg px-3 py-3.5 text-xs font-semibold text-stone-500 hover:text-stone-800">
            Desarrollado por <strong class="font-extrabold text-stone-800">VeneCode</strong> • Transformamos ideas en código
        </a>
        <p class="text-xs text-stone-500">© {{ now()->year }} GH Hoteles. Todos los derechos reservados.</p>
        <p class="pb-2 text-xs text-stone-400" data-version>Desayunos GH · {{ \App\Support\Version::actual() }}</p>
    @endif
</footer>
