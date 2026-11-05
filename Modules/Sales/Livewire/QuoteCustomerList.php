<?php

namespace Modules\Sales\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Core\Services\LookupService;
use Modules\Sales\Models\QuoteCustomer;

/** QuoteCustomerDetailsList (CR Rev 4.4, 2.1.1): search by code, name or location. */
class QuoteCustomerList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('sales.quote-customers.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(LookupService $lookups): View
    {
        return view('sales::livewire.quote-customer-list', [
            'customers' => QuoteCustomer::query()->withCount('contacts')->search($this->search)->orderBy('name')->paginate(25),
            'types' => $lookups->options('quote_customer_type'),
        ]);
    }
}
