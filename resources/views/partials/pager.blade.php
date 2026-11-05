{{-- Livewire pagination links (used as ->links('partials.pager')) --}}
@if ($paginator->hasPages())
    <nav>
        <span class="muted">
            Showing {{ $paginator->firstItem() }}-{{ $paginator->lastItem() }} of {{ $paginator->total() }}
        </span>
        <span>
            @if ($paginator->onFirstPage())
                <button class="btn btn-outline btn-sm" disabled><i class="fa-solid fa-chevron-left"></i> Previous</button>
            @else
                <button class="btn btn-outline btn-sm" wire:click="previousPage('{{ $paginator->getPageName() }}')"><i class="fa-solid fa-chevron-left"></i> Previous</button>
            @endif
            <span class="muted">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
            @if ($paginator->hasMorePages())
                <button class="btn btn-outline btn-sm" wire:click="nextPage('{{ $paginator->getPageName() }}')">Next <i class="fa-solid fa-chevron-right"></i></button>
            @else
                <button class="btn btn-outline btn-sm" disabled>Next <i class="fa-solid fa-chevron-right"></i></button>
            @endif
        </span>
    </nav>
@endif
