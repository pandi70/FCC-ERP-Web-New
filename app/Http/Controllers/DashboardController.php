<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Sales\Models\ContractReview;
use Modules\Sales\Models\Quote;
use Modules\Sales\Models\WorkOrder;

/**
 * Home page after login: one card per module of the desktop ERP launcher
 * (config/fcc_home.php) that is built in the web ERP and allowed for the user.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $open = fn (array $entry): ?string => isset($entry['route']) && Route::has($entry['route'])
            && (! isset($entry['permission']) || $user->can($entry['permission'])) ? route($entry['route']) : null;

        $cards = [];
        foreach (config('fcc_home', []) as $column) {
            foreach ($column['sections'] as $section) {
                $links = [];
                foreach ($section['items'] as $item) {
                    if (($url = $open($item)) !== null) {
                        $links[] = ['label' => $item['label'], 'url' => $url];
                    }
                }
                $url = $open($section) ?? ($links[0]['url'] ?? null);
                if ($url === null) {
                    continue; // not built yet, or not allowed for this user
                }
                $cards[] = [
                    'group' => $column['title'], 'title' => $section['title'] ?? $column['title'], 'url' => $url, 'links' => $links,
                    'icon' => $section['icon'] ?? 'fa-solid fa-cube', 'color' => $section['color'] ?? '#2563eb',
                    'description' => $section['description'] ?? null, 'stat' => $this->stat($section['stat'] ?? null),
                ];
            }
        }

        $hour = now()->hour;

        return view('home', [
            'cards' => $cards,
            'greeting' => $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening'),
        ]);
    }

    /** @return array{value: int, label: string}|null */
    private function stat(?string $key): ?array
    {
        return match ($key) {
            'open_work_orders' => ['value' => WorkOrder::query()->inCurrentUnit()->where('status', 'open')->count(), 'label' => 'open work orders'],
            'waiting_planning' => ['value' => WorkOrder::query()->inCurrentUnit()->where('status', '!=', 'cancelled')
                ->whereHas('contractReview', fn ($q) => $q->where('stage', ContractReview::APPROVED))
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('manufacturing_schedules')->whereColumn('manufacturing_schedules.work_order_id', 'work_orders.id'))
                ->count(), 'label' => 'waiting for planning'],
            'part_codes' => ['value' => DB::table('bom_part_codes')->count(), 'label' => 'part codes'],
            'open_quotes' => ['value' => Quote::query()->inCurrentUnit()->where('is_draft', false)->whereDoesntHave('workOrder')->count(), 'label' => 'quotes without an order'],
            'po_awaiting_approval' => ['value' => PurchaseOrder::query()->inCurrentUnit()->where('status', 'open')
                ->where('approval_status', 'requested')->count(), 'label' => 'POs awaiting approval'],
            'active_users' => ['value' => User::where('is_active', true)->count(), 'label' => 'active users'],
            default => null,
        };
    }
}
