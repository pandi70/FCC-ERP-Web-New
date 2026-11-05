<?php

namespace Modules\Sales\Livewire\Concerns;

use App\Models\User;
use Modules\Core\Models\Customer;
use Modules\Core\Services\LookupService;
use Modules\Sales\Models\QuoteCustomer;

/** Dropdown contents shared by the Sales screens. */
trait FormOptions
{
    /** Active customers plus any already chosen (so old records still show their customer). @return array<int, string> */
    protected function customerOptions(array $alwaysInclude = []): array
    {
        return Customer::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', array_filter($alwaysInclude)))
            ->orderBy('company_name')
            ->get(['id', 'code', 'company_name'])
            ->mapWithKeys(fn ($c) => [$c->id => "{$c->company_name} ({$c->code})"])
            ->all();
    }

    /** Active quote customers plus any already chosen. @return array<int, string> */
    protected function quoteCustomerOptions(array $alwaysInclude = []): array
    {
        return QuoteCustomer::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', array_filter($alwaysInclude)))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'location'])
            ->mapWithKeys(fn ($c) => [$c->id => $c->label()])
            ->all();
    }

    /** @return array<int, string> */
    protected function userOptions(array $alwaysInclude = []): array
    {
        return User::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', array_filter($alwaysInclude)))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /** @return array<int, string> */
    protected function lookup(string $list): array
    {
        return app(LookupService::class)->options($list);
    }

    /** Turn '' from empty form fields into null before saving. @param array<string, mixed> $data */
    protected function nullEmpty(array $data): array
    {
        return array_map(fn ($v) => $v === '' ? null : $v, $data);
    }
}
