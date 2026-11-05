<?php

namespace Modules\Sales\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Core\Services\LookupService;
use Modules\Sales\Models\Quote;

/** QuoteNumberListViewVerTwo (CR Rev 4.4, 2.2): drafts in red. */
class QuoteList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $show = 'all';

    public function mount(): void
    {
        Gate::authorize('sales.quotes.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'show'], true)) {
            $this->resetPage();
        }
    }

    public function render(LookupService $lookups): View
    {
        $quotes = Quote::query()
            ->inCurrentUnit()
            ->with(['customer:id,code,name,location', 'endUser:id,name', 'workOrder:id,wo_no'])
            ->search($this->search)
            ->when($this->show === 'draft', fn ($q) => $q->where('is_draft', true))
            ->when($this->show === 'live', fn ($q) => $q->where('is_draft', false))
            ->orderByDesc('id')
            ->paginate(25);

        return view('sales::livewire.quote-list', [
            'quotes' => $quotes,
            'statuses' => $lookups->options('quote_status'),
            'currencies' => $lookups->metaField('currency', 'code'),
        ]);
    }
}
