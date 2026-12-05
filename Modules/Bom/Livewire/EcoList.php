<?php

namespace Modules\Bom\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Bom\Services\EcoService;

/** Engineering changes: the requests and ECOs (desktop ECORequestList, ECOlist), and raising a request (desktop ECR). */
class EcoList extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = '';

    /** @var array<string, string> */
    public array $request = ['eco_type' => 'A', 'doc_type' => '', 'doc_no' => '', 'part_reference' => '', 'request_text' => ''];

    public function mount(): void
    {
        Gate::authorize('bom.eco.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function raise(EcoService $ecos)
    {
        Gate::authorize('bom.eco.raise');
        $this->resetErrorBag();
        $eco = $ecos->request($this->request, auth()->user());

        return $this->redirectRoute('bom.ecos.show', $eco->eco_no);
    }

    public function render(): View
    {
        $term = trim($this->search);
        $rows = DB::table('bom_ecos')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('eco_no', 'like', "%{$term}%")->orWhere('doc_no', 'like', "%{$term}%")->orWhere('part_reference', 'like', "%{$term}%")->orWhere('request_text', 'like', "%{$term}%")))
            ->when($this->status !== '', fn ($q) => match ($this->status) {
                'requested' => $q->whereNull('accepted_on')->whereNull('rejected_on'),
                'rejected' => $q->whereNotNull('rejected_on'),
                'open' => $q->whereNotNull('accepted_on')->whereNull('approved_at')->whereNull('short_closed_at'),
                'approval' => $q->where('issued', true)->whereNull('approved_at')->whereNull('short_closed_at'),
                'approved' => $q->whereNotNull('approved_at'),
                'short_closed' => $q->whereNotNull('short_closed_at'),
                default => $q,
            })
            ->orderByDesc('requested_on')->orderByDesc('eco_no')->paginate(25);

        return view('bom::livewire.eco-list', ['rows' => $rows, 'statuses' => EcoService::STATUSES, 'docTypes' => config('fcc_bom_eco.doc_types'), 'types' => config('fcc_bom_eco.types')]);
    }
}
