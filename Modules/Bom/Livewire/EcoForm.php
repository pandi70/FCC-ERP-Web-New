<?php

namespace Modules\Bom\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Bom\Services\EcoService;

/** One engineering change: the request and its decision, the ECO and its approval, and change management. */
class EcoForm extends Component
{
    #[Locked]
    public string $ecoNo;

    public string $interchangeable = '';

    public string $reason = '';

    /** @var array<string, mixed> */
    public array $eco = ['change_text' => '', 'change_category' => '', 'customer_approval' => '', 'impact_supplied' => '', 'impact_top_part' => '', 'inventory_value' => '', 'rework_cost' => '', 'scrap_value' => ''];

    /** @var array<string, bool> */
    public array $recall = [];

    /** @var array<string, string> */
    public array $verify = ['remarks' => '', 'implemented' => ''];

    /** @var array<string, array<string, string>> */
    public array $cm = [];

    public string $notice = '';

    public function mount(string $ecoNo, EcoService $ecos): void
    {
        Gate::authorize('bom.eco.view');
        $e = $ecos->find($ecoNo);
        $this->ecoNo = $e->eco_no;
        $this->load($ecos);
    }

    private function load(EcoService $ecos): void
    {
        $e = $ecos->find($this->ecoNo);
        $flag = fn ($v) => $v === null ? '' : ((bool) $v ? '1' : '0');
        $this->eco = ['change_text' => (string) ($e->change_text ?? $e->request_text), 'change_category' => (string) $e->change_category, 'customer_approval' => $flag($e->customer_approval),
            'impact_supplied' => $flag($e->impact_supplied), 'impact_top_part' => $flag($e->impact_top_part), 'inventory_value' => (string) $e->inventory_value, 'rework_cost' => (string) $e->rework_cost, 'scrap_value' => (string) $e->scrap_value];
        $this->recall = DB::table('bom_eco_codes')->where('eco_no', $this->ecoNo)->pluck('shipped_recall', 'code')->map(fn ($v) => (bool) $v)->all();
        $this->cm = DB::table('bom_eco_dispositions')->where('eco_no', $this->ecoNo)->get()->mapWithKeys(fn ($d) => [$d->part_number => collect(array_keys(config('fcc_bom_eco.stages')))->mapWithKeys(fn ($s) => [$s => (string) $d->{"{$s}_action"}])->all()])->all();
    }

    private function act(string $permission, callable $action, string $notice): void
    {
        Gate::authorize($permission);
        $this->resetErrorBag();
        $action(app(EcoService::class));
        $this->load(app(EcoService::class));
        $this->notice = $notice;
    }

    public function accept(): void
    {
        $this->act('bom.eco.accept', fn ($s) => $s->decide($this->ecoNo, true, $this->interchangeable === '' ? null : $this->interchangeable === '1', null, auth()->user()), 'Engineering change request is accepted.');
    }

    public function reject(): void
    {
        $this->act('bom.eco.accept', fn ($s) => $s->decide($this->ecoNo, false, $this->interchangeable === '' ? null : $this->interchangeable === '1', $this->reason === '' ? null : (int) $this->reason, auth()->user()), 'Engineering change request is rejected.');
    }

    public function saveEco(): void
    {
        $this->act('bom.eco.raise', fn ($s) => $s->saveEco($this->ecoNo, $this->eco, $this->recall, auth()->user()), 'ECO is updated successfully.');
    }

    public function issue(): void
    {
        $this->act('bom.eco.raise', fn ($s) => $s->issue($this->ecoNo), 'ECO issued for approval.');
    }

    public function approve(): void
    {
        $this->act('bom.eco.approve', fn ($s) => $s->approve($this->ecoNo, auth()->user()), 'ECO changes approved. The document has moved to its next issue.');
    }

    public function returnEco(): void
    {
        $this->act('bom.eco.approve', fn ($s) => $s->returnForCorrection($this->ecoNo, auth()->user()), 'ECO returned for correction.');
    }

    public function shortClose(): void
    {
        $this->act('bom.eco.approve', fn ($s) => $s->shortClose($this->ecoNo, auth()->user()), 'ECO is short-closed.');
    }

    public function saveVerification(): void
    {
        $this->act('bom.eco.approve', fn ($s) => $s->verify($this->ecoNo, $this->verify['remarks'], $this->verify['implemented'] === '' ? null : $this->verify['implemented'] === '1', auth()->user()), 'ECO verified.');
    }

    public function saveDispositions(): void
    {
        $this->act('bom.eco.raise', fn ($s) => $s->saveDispositions($this->ecoNo, app(UnitContext::class)->id(), $this->cm, auth()->user()), 'Disposition actions saved.');
    }

    public function issueDispositions(): void
    {
        $this->act('bom.eco.raise', fn ($s) => $s->issueDispositions($this->ecoNo), 'Disposition actions issued for approval.');
    }

    public function approveDispositions(): void
    {
        $this->act('bom.eco.approve', fn ($s) => $s->approveDispositions($this->ecoNo, auth()->user()), 'Disposition actions approved.');
    }

    public function returnDispositions(): void
    {
        $this->act('bom.eco.approve', fn ($s) => $s->returnDispositions($this->ecoNo), 'Disposition actions returned.');
    }

    public function render(EcoService $ecos): View
    {
        $e = $ecos->find($this->ecoNo);
        $status = EcoService::status($e);
        $saved = DB::table('bom_eco_codes')->where('eco_no', $this->ecoNo)->get();
        $editable = in_array($status, ['accepted', 'draft'], true);
        $dispositions = DB::table('bom_eco_dispositions as d')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'd.part_number')->where('d.eco_no', $this->ecoNo)->orderBy('d.part_number')->get(['d.*', 'p.description']);
        $pipeline = $e->eco_at !== null && ! $e->cm_issued && $e->cm_approved_at === null && ! in_array($status, ['rejected', 'short_closed'], true) ? $ecos->pipeline($this->ecoNo, app(UnitContext::class)->id()) : collect();

        return view('bom::livewire.eco-form', [
            'e' => $e, 'status' => $status, 'statuses' => EcoService::STATUSES, 'editable' => $editable,
            'codes' => $editable ? $ecos->documentCodes($this->ecoNo) : $saved, 'docTypes' => config('fcc_bom_eco.doc_types'), 'types' => config('fcc_bom_eco.types'),
            'reasons' => config('fcc_bom_eco.rejection_reasons'), 'categories' => config('fcc_bom_eco.change_categories'), 'stages' => config('fcc_bom_eco.stages'),
            'actions' => collect(config('fcc_bom_eco.stages'))->keys()->mapWithKeys(fn ($s) => [$s => EcoService::actions($s)])->all(), 'allActions' => collect(config('fcc_bom_eco.actions'))->map(fn ($a) => $a[0])->all(),
            'pipeline' => $pipeline, 'dispositions' => $dispositions,
            'document' => DB::table('bom_documents')->where('ref_document', $e->doc_no)->first(),
        ]);
    }
}
