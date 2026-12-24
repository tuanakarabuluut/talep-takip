@if ($paginator->hasPages())
    <nav class="pages" aria-label="Sayfalar">
        <span class="muted small">{{ $paginator->total() }} kayıt, sayfa {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
        <div>
            @unless ($paginator->onFirstPage())
                <a class="btn plain" href="{{ $paginator->previousPageUrl() }}" rel="prev">Önceki</a>
            @endunless
            @if ($paginator->hasMorePages())
                <a class="btn plain" href="{{ $paginator->nextPageUrl() }}" rel="next">Sonraki</a>
            @endif
        </div>
    </nav>
@endif
