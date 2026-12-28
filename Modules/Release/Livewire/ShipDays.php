<?php

namespace Modules\Release\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Release\Services\ReleaseService;

/** FG to ship days (desktop SHI_FGtoShipDays): FG-to-pack and pack-to-ship days per WO type code; their sum is BOA-6C. */
class ShipDays extends Component
{
    /** @var array<string, array{fg_to_pack: string, pack_to_ship: string}> */
    public array $days = [];

    public string $newCode = '';

    public string $notice = '';

    public function mount(ReleaseService $release): void
    {
        Gate::authorize('release.view');
        $this->load($release);
    }

    private function load(ReleaseService $release): void
    {
        $this->days = $release->shipDays()->mapWithKeys(fn ($r) => [$r->code => ['fg_to_pack' => (string) $r->fg_to_pack, 'pack_to_ship' => (string) $r->pack_to_ship]])->all();
    }

    public function save(ReleaseService $release, string $code): void
    {
        Gate::authorize('release.masters');
        $this->resetErrorBag();
        $row = $this->days[$code] ?? ['fg_to_pack' => '0', 'pack_to_ship' => '0'];
        try {
            $release->saveShipDays($code, $row['fg_to_pack'], $row['pack_to_ship'], auth()->user()->empcode ?: auth()->user()->username);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $k => $m) {
                $this->addError($k === 'code' ? 'newCode' : "days.{$code}.{$k}", $m[0]);
            }

            return;
        }
        $this->notice = "Days for {$code} saved.";
        $this->load($release);
    }

    public function add(ReleaseService $release): void
    {
        Gate::authorize('release.masters');
        $code = strtoupper(trim($this->newCode));
        $this->days[$code] = $this->days[$code] ?? ['fg_to_pack' => '0', 'pack_to_ship' => '0'];
        $this->save($release, $code);
        $this->newCode = '';
    }

    public function render(ReleaseService $release): View
    {
        return view('release::livewire.ship-days', ['rows' => $release->shipDays()]);
    }
}
