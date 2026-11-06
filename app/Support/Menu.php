<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Builds the sidebar from each module's config/menu.php (registered under
 * config('fcc_menu.<module>')). Like the desktop ERP, only the open module's menu is
 * shown: the module whose menu has the current screen, otherwise the one whose screens
 * share the current route's prefix. An item is shown only when the user has its
 * permission, and a group only when it has at least one visible item.
 */
class Menu
{
    private const NAMES = ['core' => 'Administration', 'sales' => 'Sales', 'machineshop' => 'Machine Shop', 'planning' => 'Planning', 'bom' => 'Bill of Materials', 'purchase' => 'Purchase', 'stores' => 'Stores', 'mrp' => 'MRP', 'quality' => 'Quality', 'ppc' => 'PPC', 'release' => 'Product Release'];

    /**
     * @return array<int, array{title: string, items: array<int, array{label: string, icon: string, url: string, active: bool}>}>
     */
    public function for(?Authenticatable $user): array
    {
        if ($user === null) {
            return [];
        }

        $modules = config('fcc_menu', []);
        $current = $this->currentModule($modules);
        $groups = [];

        foreach ($current === null ? $modules : [$modules[$current]] as $moduleGroups) {
            foreach ($moduleGroups as $group) {
                $items = [];

                foreach ($group['items'] as $item) {
                    if (isset($item['permission']) && ! $user->can($item['permission'])) {
                        continue;
                    }
                    if (! Route::has($item['route'])) {
                        continue;
                    }

                    $items[] = [
                        'label' => $item['label'],
                        'icon' => $item['icon'] ?? 'fa-solid fa-circle',
                        'url' => route($item['route']),
                        'active' => request()->routeIs(...$this->patterns($item)),
                    ];
                }

                if ($items !== []) {
                    $groups[] = ['title' => $group['title'], 'items' => $items];
                }
            }
        }

        return $groups;
    }

    /** Name of the module the current screen belongs to (topbar breadcrumb), or null. */
    public function moduleName(): ?string
    {
        $key = $this->currentModule(config('fcc_menu', []));

        return $key === null ? null : (self::NAMES[$key] ?? ucfirst($key));
    }

    /** Key of the module the current screen belongs to, or null when none does. */
    private function currentModule(array $modules): ?string
    {
        foreach ($modules as $key => $groups) {
            foreach ($groups as $group) {
                foreach ($group['items'] as $item) {
                    if (request()->routeIs(...$this->patterns($item))) {
                        return $key;
                    }
                }
            }
        }

        $prefix = Str::before((string) request()->route()?->getName(), '.');
        foreach ($modules as $key => $groups) {
            foreach ($groups as $group) {
                foreach ($group['items'] as $item) {
                    if ($prefix !== '' && Str::before($item['route'], '.') === $prefix) {
                        return $key;
                    }
                }
            }
        }

        return null;
    }

    /** e.g. route core.customers.index is active on any core.customers.* page */
    private function patterns(array $item): array
    {
        return (array) ($item['active'] ?? Str::beforeLast($item['route'], '.').'.*');
    }
}
