@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Paginacja">
        @if ($paginator->onFirstPage())
            <span class="pagination-link is-disabled" aria-disabled="true">‹ <span>Poprzednia</span></span>
        @else
            <a class="pagination-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ <span>Poprzednia</span></a>
        @endif

        <span class="pagination-pages">
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="pagination-ellipsis" aria-hidden="true">{{ $element }}</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="pagination-link is-current" aria-current="page" aria-label="Strona {{ $page }}">{{ $page }}</span>
                        @else
                            <a class="pagination-link" href="{{ $url }}" aria-label="Strona {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach
        </span>

        @if ($paginator->hasMorePages())
            <a class="pagination-link" href="{{ $paginator->nextPageUrl() }}" rel="next"><span>Następna</span> ›</a>
        @else
            <span class="pagination-link is-disabled" aria-disabled="true"><span>Następna</span> ›</span>
        @endif
    </nav>
@endif
