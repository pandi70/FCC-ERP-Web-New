<?php

namespace Modules\Core\Services;

use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Modules\Core\Models\LookupValue;

/**
 * Reads lookup lists for dropdowns (cached) and allocates ids for new values.
 */
class LookupService
{
    /** @return array<string, array{label: string, group: string, legacy_table?: string, fields?: array<string, string>}> */
    public function definitions(): array
    {
        return config('fcc_lookups', []);
    }

    /** @return array{label: string, group: string, legacy_table?: string, fields?: array<string, string>} */
    public function definition(string $list): array
    {
        return $this->definitions()[$list] ?? throw new InvalidArgumentException("Unknown lookup list [{$list}].");
    }

    public function exists(string $list): bool
    {
        return array_key_exists($list, $this->definitions());
    }

    /**
     * Active values for a dropdown: legacy_id => name.
     *
     * @return array<int, string>
     */
    public function options(string $list): array
    {
        $this->definition($list);

        return Cache::rememberForever($this->cacheKey($list), fn () => LookupValue::query()
            ->where('list', $list)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name', 'legacy_id')
            ->all());
    }

    /**
     * One extra field of every value in a list, e.g. currency codes: legacy_id => 'USD'.
     * Falls back to the name when the field is empty.
     *
     * @return array<int, string>
     */
    public function metaField(string $list, string $field): array
    {
        $this->definition($list);

        return Cache::rememberForever($this->cacheKey($list).':'.$field, fn () => LookupValue::query()
            ->where('list', $list)
            ->get(['legacy_id', 'name', 'meta'])
            ->mapWithKeys(fn ($v) => [$v->legacy_id => ($v->meta[$field] ?? null) ?: $v->name])
            ->all());
    }

    /** Display name for a stored id (including inactive values, so old records still read correctly). */
    public function name(string $list, ?int $legacyId): ?string
    {
        if ($legacyId === null) {
            return null;
        }

        return LookupValue::query()->where('list', $list)->where('legacy_id', $legacyId)->value('name');
    }

    /** Next free id in a list; new values continue after the imported legacy ids. */
    public function nextId(string $list): int
    {
        return (int) LookupValue::query()->where('list', $list)->max('legacy_id') + 1;
    }

    public function forget(string $list): void
    {
        Cache::forget($this->cacheKey($list));
        foreach (array_keys($this->definitions()[$list]['fields'] ?? []) as $field) {
            Cache::forget($this->cacheKey($list).':'.$field);
        }
    }

    private function cacheKey(string $list): string
    {
        return 'lookup:'.$list;
    }
}
