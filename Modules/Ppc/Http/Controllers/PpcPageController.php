<?php

namespace Modules\Ppc\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Ppc\Services\AssemblyOrderService;

class PpcPageController extends Controller
{
    public function screen(string $title, string $component): View
    {
        return view('ppc::pages.page', ['title' => $title, 'component' => $component, 'params' => []]);
    }

    public function orderPrint(int $order, AssemblyOrderService $orders): View
    {
        $row = DB::table('ppc_assembly_orders')->where('id', $order)->where('unit', app(UnitContext::class)->id())->first();
        abort_if($row === null, 404);

        return view('ppc::print.order', ['order' => $row, 'company' => config('fcc.company')] + $orders->printData($row));
    }
}
