{{--
    Paginación táctil en español: Anterior / Siguiente en celular y además números en pantallas anchas.
    Uso: {{ $lista->links('components.paginacion') }}
--}}
@if ($paginator->hasPages())
    <nav aria-label="Páginas" class="space-y-2">
        <div class="flex items-center justify-between gap-2">
            @if ($paginator->onFirstPage())
                <button type="button" class="btn btn-secundario px-4" disabled>‹ Anterior</button>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn btn-secundario px-4">‹ Anterior</a>
            @endif

            <p class="text-center text-sm font-extrabold sm:hidden">
                Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}
            </p>

            <ul class="hidden flex-wrap items-center justify-center gap-1 sm:flex">
                @foreach ($elements as $elemento)
                    @if (is_string($elemento))
                        <li class="px-2 font-bold text-stone-500" aria-hidden="true">…</li>
                    @else
                        @foreach ($elemento as $pagina => $url)
                            <li>
                                @if ($pagina === $paginator->currentPage())
                                    <span class="btn btn-primario min-w-12 px-3" aria-current="page">{{ $pagina }}</span>
                                @else
                                    <a href="{{ $url }}" class="btn btn-secundario min-w-12 px-3" aria-label="Página {{ $pagina }}">{{ $pagina }}</a>
                                @endif
                            </li>
                        @endforeach
                    @endif
                @endforeach
            </ul>

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn btn-secundario px-4">Siguiente ›</a>
            @else
                <button type="button" class="btn btn-secundario px-4" disabled>Siguiente ›</button>
            @endif
        </div>
    </nav>
@endif
