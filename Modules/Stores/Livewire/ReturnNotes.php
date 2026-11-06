<?php

namespace Modules\Stores\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Stores\Services\IssueService;

/** Return note: goods coming back from assembly, in stock once Stores accepts (desktop Return Note). */
class ReturnNotes extends Component
{
    use WithPagination;

    public string $issueNo = '';

    public string $reason = '';

    /** @var array<int|string, mixed> issue line id => quantity */
    public array $qty = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('stores.view');
    }

    private function issue(): ?object
    {
        return trim($this->issueNo) === '' ? null : DB::table('str_issues')->where('unit', app(UnitContext::class)->id())->where('issue_no', trim($this->issueNo))->first();
    }

    public function save(IssueService $service): void
    {
        Gate::authorize('stores.issue');
        $issue = $this->issue();
        if ($issue === null) {
            $this->addError('issueNo', 'Kindly enter a valid issue number.');

            return;
        }
        $note = $service->raiseReturn($issue->id, $this->qty, $this->reason, now()->toDateString(), auth()->user());
        $this->notice = "Return note {$note->ret_no} raised. Stores must accept it.";
        [$this->issueNo, $this->reason, $this->qty] = ['', '', []];
    }

    public function accept(int $id, IssueService $service): void
    {
        Gate::authorize('stores.issue');
        abort_unless(DB::table('str_return_notes')->where('id', $id)->where('unit', app(UnitContext::class)->id())->exists(), 404);
        $service->acceptReturn($id, auth()->user());
        $this->notice = 'Return note accepted: the stock is back.';
    }

    public function render(): View
    {
        $issue = $this->issue();

        return view('stores::livewire.return-notes', [
            'issue' => $issue, 'lines' => $issue ? DB::table('str_issue_lines')->where('issue_id', $issue->id)->whereColumn('qty', '>', 'qty_returned')->orderBy('sno')->get() : collect(),
            'rows' => DB::table('str_return_notes')->where('unit', app(UnitContext::class)->id())->orderBy('accepted')->orderByDesc('id')->paginate(25),
        ]);
    }
}
