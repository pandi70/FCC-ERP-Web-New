<?php

namespace Modules\Sales\Providers;

use App\Support\ModuleServiceProvider;
use Livewire\Livewire;
use Modules\Sales\Livewire\AcknowledgementForm;
use Modules\Sales\Livewire\AcknowledgementList;
use Modules\Sales\Livewire\ContractReviewApprovals;
use Modules\Sales\Livewire\ContractReviewForm;
use Modules\Sales\Livewire\ContractReviewList;
use Modules\Sales\Livewire\QuoteCustomerForm;
use Modules\Sales\Livewire\QuoteCustomerList;
use Modules\Sales\Livewire\QuoteForm;
use Modules\Sales\Livewire\QuoteList;
use Modules\Sales\Livewire\WorkOrderList;

/**
 * App Engg & Contracts, following "CR - Rev 4.4" chapter 2: quote customer, quote register,
 * order acknowledgement (work order creation), contract review and its approval.
 */
class SalesServiceProvider extends ModuleServiceProvider
{
    protected function key(): string
    {
        return 'sales';
    }

    protected function path(): string
    {
        return dirname(__DIR__);
    }

    public function register(): void
    {
        parent::register();

        if (! $this->app->configurationIsCached()) {
            config()->set('fcc_sales', require $this->path().'/config/sales.php');
            config()->set('fcc_sales_valve_sheet', require $this->path().'/config/valve_spec_sheet.php');
        }
    }

    public function boot(): void
    {
        parent::boot();

        foreach ([
            'quote-customer-list' => QuoteCustomerList::class, 'quote-customer-form' => QuoteCustomerForm::class,
            'quote-list' => QuoteList::class, 'quote-form' => QuoteForm::class,
            'acknowledgement-list' => AcknowledgementList::class, 'acknowledgement-form' => AcknowledgementForm::class,
            'work-order-list' => WorkOrderList::class,
            'contract-review-list' => ContractReviewList::class, 'contract-review-form' => ContractReviewForm::class,
            'contract-review-approvals' => ContractReviewApprovals::class,
        ] as $name => $class) {
            Livewire::component("sales.{$name}", $class);
        }
    }
}
