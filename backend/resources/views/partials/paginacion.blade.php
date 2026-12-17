{{-- Sirve para paginate() y simplePaginate(). --}}
@if ($paginator->hasPages())
    <nav class="paginacion" aria-label="Paginación">
        <span class="suave">
            Página {{ $paginator->currentPage() }}
            @if ($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                de {{ $paginator->lastPage() }} · {{ number_format($paginator->total()) }} resultados
            @endif
        </span>
        <span class="botones">
            @if ($paginator->onFirstPage())
                <span class="boton secundario" aria-disabled="true">‹ Anterior</span>
            @else
                <a class="boton secundario" href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ Anterior</a>
            @endif

            @if ($paginator->hasMorePages())
                <a class="boton secundario" href="{{ $paginator->nextPageUrl() }}" rel="next">Siguiente ›</a>
            @else
                <span class="boton secundario" aria-disabled="true">Siguiente ›</span>
            @endif
        </span>
    </nav>
@endif
