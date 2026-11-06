<?php

namespace Modules\MachineShop\Livewire;

use App\Support\UnitContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Json;
use Livewire\Component;
use Modules\MachineShop\Services\ShopOrderService;
use Modules\Stores\Services\PartSearch;

/** New shop order: the part to make and the raw material it needs. */
class ShopOrderForm extends Component
{
    /** @var array<string, mixed> */
    public array $form = [];

    /** @var list<array<string, mixed>> */
    public array $materials = [];

    public function mount(): void
    {
        Gate::authorize('machineshop.order');
        $this->form = ['order_date' => now()->toDateString(), 'req_date' => now()->toDateString(), 'part_number' => '', 'qty' => '', 'serial_no' => ''];
        $this->materials = [['part_number' => '', 'qty' => '']];
    }

    public function addMaterial(): void
    {
        $this->materials[] = ['part_number' => '', 'qty' => ''];
    }

    public function removeMaterial(int $i): void
    {
        unset($this->materials[$i]);
        $this->materials = array_values($this->materials);
    }

    #[Json]
    public function searchParts(string $term, string $by = 'number'): array
    {
        return app(PartSearch::class)->search($term, $by);
    }

    public function save(ShopOrderService $service)
    {
        Gate::authorize('machineshop.order');
        $this->validate(['form.order_date' => ['required', 'date'], 'form.req_date' => ['required', 'date'], 'form.qty' => ['required', 'numeric'], 'form.serial_no' => ['nullable', 'string', 'max:40']], [], ['form.order_date' => 'order date', 'form.req_date' => 'required date', 'form.qty' => 'quantity']);
        $order = $service->create(app(UnitContext::class)->id(), $this->form, $this->materials, auth()->user());
        session()->flash('status', "{$order->order_no} updated successfully.");

        return $this->redirectRoute('machineshop.orders.show', $order->id);
    }

    public function render(): View
    {
        return view('machineshop::livewire.shop-order-form');
    }
}
