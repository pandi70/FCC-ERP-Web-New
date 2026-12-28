{{-- Default Livewire simple pagination: Previous / Next without a total. --}}
@if ($paginator->hasPages())
    <nav>
        <span class="muted">Page {{ $paginator->currentPage() }}</span>
        <span>
            <button class="btn btn-outline btn-sm" @if ($paginator->onFirstPage()) disabled @else wire:click="previousPage('{{ $paginator->getPageName() }}')" @endif><i class="fa-solid fa-chevron-left"></i> Previous</button>
            <button class="btn btn-outline btn-sm" @if (! $paginator->hasMorePages()) disabled @else wire:click="nextPage('{{ $paginator->getPageName() }}')" @endif>Next <i class="fa-solid fa-chevron-right"></i></button>
        </span>
    </nav>
@endif
