<?php

namespace Modules\Bom\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Bom\Services\MasterApprovalService;
use Modules\Bom\Support\BomMasters;

/**
 * Approval list (desktop toolbar "Approval": PartcodeList / MaterialCodeList / PartnumberList
 * FillBasicDetails("A")): the codes awaiting approval, approved or returned for correction here.
 */
class MasterApprovals extends Component
{
    use WithPagination;

    #[Url]
    public string $master = 'part-codes';

    #[Url(as: 'q')]
    public string $search = '';

    /** @var list<int> */
    public array $selected = [];

    public ?int $returning = null;

    public string $reason = '';

    public string $notice = '';

    /** @var list<string> */
    public array $problems = [];

    public function mount(): void
    {
        Gate::authorize('bom.masters.approve');
        if (! array_key_exists($this->master, $this->masters())) {
            $this->master = 'part-codes';
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'master'], true)) {
            $this->resetPage();
            $this->selected = [];
            $this->returning = null;
        }
    }

    public function approve(int $id, MasterApprovalService $approvals): void
    {
        $this->approveIds([$id], $approvals);
    }

    public function approveSelected(MasterApprovalService $approvals): void
    {
        $this->approveIds(array_map('intval', $this->selected), $approvals);
        $this->selected = [];
    }

    public function startReturn(int $id): void
    {
        $this->returning = $id;
        $this->reason = '';
        $this->resetErrorBag();
    }

    public function confirmReturn(MasterApprovalService $approvals): void
    {
        Gate::authorize('bom.masters.approve');
        $approvals->returnForCorrection($this->master, (int) $this->returning, $this->reason, auth()->user());
        $code = $this->code((int) $this->returning);
        $this->returning = null;
        $this->reason = '';
        $this->problems = [];
        $this->notice = "{$code} returned for correction.";
    }

    public function render(): View
    {
        $def = BomMasters::definition($this->master);
        $key = $def['key'][0];
        $columns = $def['list'];
        $query = $this->awaiting($def);
        $term = trim($this->search);
        if ($term !== '') {
            $query->where(function ($q) use ($def, $term) {
                foreach ($def['search'] as $column) {
                    $q->orWhere($column, 'like', '%'.addcslashes($term, '%_\\').'%');
                }
            });
        }

        return view('bom::livewire.master-approvals', [
            'def' => $def, 'columns' => $columns,
            'rows' => $query->select(array_unique(array_merge(['id', 'created_by_code', 'modified_by_code', 'legacy_created_at', 'legacy_modified_at'], array_keys($columns))))
                ->orderByDesc('updated_at')->orderBy($key)->paginate(50),
            'counts' => collect($this->masters())->map(fn ($d) => $this->awaiting($d)->count())->all(),
            'masters' => $this->masters(),
        ]);
    }

    /** @param list<int> $ids */
    private function approveIds(array $ids, MasterApprovalService $approvals): void
    {
        Gate::authorize('bom.masters.approve');
        $done = [];
        $this->problems = [];
        foreach ($ids as $id) {
            try {
                $approvals->approve($this->master, $id, auth()->user());
                $done[] = $this->code($id);
            } catch (ValidationException $e) {
                $this->problems[] = $this->code($id).': '.collect($e->errors())->flatten()->first();
            }
        }
        $this->notice = $done === [] ? '' : 'Approved: '.implode(', ', $done).'.';
    }

    private function awaiting(array $def)
    {
        return DB::table($def['table'])->where($def['filter'] ?? [])->where('approval_status', 'awaiting');
    }

    private function code(int $id): string
    {
        $def = BomMasters::definition($this->master);

        return (string) DB::table($def['table'])->where('id', $id)->value($def['key'][0]);
    }

    /** Masters with approval, in desktop menu order. @return array<string, array<string, mixed>> */
    private function masters(): array
    {
        return array_filter(BomMasters::all(), fn ($d) => $d['approval'] ?? false);
    }
}
