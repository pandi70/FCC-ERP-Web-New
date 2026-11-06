<?php

namespace Modules\Ppc\Livewire;

use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Modules\Purchase\Livewire\PurchaseMasters;

/** PPC master tables (desktop "List of Master Tables" and the Masters menu), driven by config/masters.php. */
class PpcMasters extends PurchaseMasters
{
    #[Url]
    public string $master = 'activities';

    protected function configKey(): string
    {
        return 'fcc_ppc_masters';
    }

    protected function firstMaster(): string
    {
        return 'activities';
    }

    protected function viewPermission(): string
    {
        return 'ppc.view';
    }

    protected function managePermission(): string
    {
        return 'ppc.masters';
    }

    protected function sources(): array
    {
        $list = fn (string $table) => DB::table($table)->orderBy('code')->pluck('description', 'code')->all();

        return ['ao_types' => $list('ppc_ao_types'), 'activities' => $list('ppc_activities'), 'colours' => $list('ppc_colour_shades'), 'paints' => $list('ppc_paints'), 'res_groups' => $list('ppc_res_groups'),
            'tests' => $list('ppc_test_descriptions'), 'test_types' => $list('ppc_test_types'), 'responsibilities' => $list('ppc_test_responsibilities')];
    }
}
