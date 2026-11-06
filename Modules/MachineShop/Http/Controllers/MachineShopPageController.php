<?php

namespace Modules\MachineShop\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MachineShopPageController extends Controller
{
    public function screen(string $title, string $component): View
    {
        return view('machineshop::pages.page', ['title' => $title, 'component' => $component, 'params' => []]);
    }

    public function order(int $order): View
    {
        $row = DB::table('ms_shop_orders')->where('id', $order)->where('unit', app(UnitContext::class)->id())->first();
        abort_if($row === null, 404);

        return view('machineshop::pages.page', ['title' => "Shop Order {$row->order_no}", 'component' => 'machineshop.order-view', 'params' => ['orderId' => $row->id]]);
    }
}
