<?php

namespace Modules\Stores\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Stores\Models\Grn;

/** One GRN with Quality's split of each line. */
class GrnView extends Component
{
    public Grn $grn;

    public function mount(Grn $grn): void
    {
        Gate::authorize('stores.view');
        $this->grn = $grn;
    }

    public function render(): View
    {
        return view('stores::livewire.grn-view', [
            'g' => $this->grn->load('lines'),
            'transporter' => $this->grn->transporter_id ? DB::table('str_transporters')->where('id', $this->grn->transporter_id)->value('name') : null,
        ]);
    }
}
