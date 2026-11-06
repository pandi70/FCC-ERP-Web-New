<?php

namespace Modules\Ppc\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Ppc\Services\PpcService;

/** Manufacturing Resource Plan (desktop Manufacturingcapablityplan): production resources. Test flange and fastener tabs were never finished. */
class Resources extends Component
{
    use WithPagination;

    /** @var array<string, mixed> */
    public array $form = ['part_number' => '', 'group_code' => '', 'sub_group_code' => '', 'capability' => '', 'calib_status' => '', 'next_assess_on' => '', 'replace_on' => '', 'avail_qty' => '0', 'max_flag' => false, 'active' => true];

    public string $search = '';

    public string $fGroup = '';

    public bool $fMax = false;

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('ppc.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFormGroupCode(): void
    {
        $this->form['sub_group_code'] = '';
    }

    public function edit(int $id): void
    {
        Gate::authorize('ppc.resources');
        $row = (array) DB::table('ppc_resources')->find($id);
        $this->form = array_intersect_key($row, $this->form);
        $this->form['max_flag'] = (bool) $this->form['max_flag'];
        $this->form['active'] = (bool) $this->form['active'];
    }

    public function save(PpcService $ppc): void
    {
        Gate::authorize('ppc.resources');
        $this->validate(['form.part_number' => 'required', 'form.group_code' => 'required', 'form.sub_group_code' => 'required', 'form.capability' => 'required|max:50', 'form.calib_status' => 'required', 'form.next_assess_on' => 'required|date', 'form.replace_on' => 'required|date', 'form.avail_qty' => 'required|integer|min:0'], [], [
            'form.part_number' => 'part number', 'form.group_code' => 'resource group', 'form.sub_group_code' => 'resource sub-group', 'form.capability' => 'capability', 'form.calib_status' => 'calibration status', 'form.next_assess_on' => 'next assessment date', 'form.replace_on' => 'expected replacement date', 'form.avail_qty' => 'available quantity']);
        $ppc->saveResource($this->form, auth()->user()->empcode ?: auth()->user()->username);
        $this->reset('form');
        $this->notice = 'Resource saved.';
    }

    public function render(): View
    {
        $term = trim($this->search);

        return view('ppc::livewire.resources', [
            'groups' => DB::table('ppc_res_groups')->orderBy('description')->pluck('description', 'code')->all(),
            'subGroups' => DB::table('ppc_res_sub_groups')->where('group_code', $this->form['group_code'])->orderBy('description')->pluck('description', 'code')->all(),
            'calibs' => DB::table('ppc_calib_statuses')->orderBy('code')->pluck('description', 'code')->all(),
            'rows' => DB::table('ppc_resources as r')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'r.part_number')->leftJoin('ppc_res_groups as g', 'g.code', '=', 'r.group_code')->leftJoin('ppc_res_sub_groups as s', fn ($j) => $j->on('s.code', '=', 'r.sub_group_code')->on('s.group_code', '=', 'r.group_code'))->leftJoin('ppc_calib_statuses as c', 'c.code', '=', 'r.calib_status')
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('r.part_number', 'like', "%{$term}%")->orWhere('r.capability', 'like', "%{$term}%")))->when($this->fGroup !== '', fn ($q) => $q->where('r.group_code', $this->fGroup))->when($this->fMax, fn ($q) => $q->where('r.max_flag', true))
                ->orderBy('r.part_number')->select('r.*', 'p.description', 'g.description as group_name', 's.description as sub_group', 'c.description as calibration')->paginate(25),
        ]);
    }
}
