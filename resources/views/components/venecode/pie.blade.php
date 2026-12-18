{{-- Pie discreto de VeneCode para el acceso y las pantallas del equipo. --}}
<footer {{ $attributes->class('text-center') }}>
    <a href="https://venecode.com" target="_blank" rel="noopener noreferrer"
       class="inline-block min-h-12 rounded-lg px-3 py-3.5 text-xs font-semibold text-stone-500 hover:text-stone-800">
        Desarrollado con <span role="img" aria-label="amor">❤️</span> por <strong class="font-extrabold text-stone-800">VeneCode</strong> • Transformamos ideas en código
    </a>
    <p class="pb-2 text-xs text-stone-400" data-version>Desayunos GH · {{ \App\Support\Version::actual() }}</p>
</footer>
