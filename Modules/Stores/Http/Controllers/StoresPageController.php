<?php

namespace Modules\Stores\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Stores\Models\Grn;

class StoresPageController extends Controller
{
    /** Any screen: the Livewire component does the work. */
    public function screen(string $title, string $component): View
    {
        return view('stores::pages.page', ['title' => $title, 'component' => $component, 'params' => []]);
    }

    public function dc(int $dc): View
    {
        $row = $this->unitDc($dc);

        return view('stores::pages.page', ['title' => "DC {$row->dc_no}", 'component' => 'stores.dc-view', 'params' => ['dcId' => $row->id]]);
    }

    public function dcPrint(int $dc): View
    {
        $row = $this->unitDc($dc);

        return view('stores::print.dc', ['dc' => $row, 'lines' => DB::table('str_dc_lines')->where('dc_id', $row->id)->orderBy('sno')->get(), 'company' => config('fcc.company'),
            'supplier' => DB::table('pur_suppliers')->find($row->supplier_id), 'transporter' => DB::table('str_transporters')->where('id', $row->transporter_id)->value('name')]);
    }

    public function assemblyPrint(string $issNo): View
    {
        $order = DB::table('str_issue_orders')->where('iss_no', $issNo)->where('unit', app(UnitContext::class)->id())->first();
        abort_if($order === null, 404);

        return view('stores::print.assembly-order', ['order' => $order, 'company' => config('fcc.company'), 'tag' => DB::table('mrp_serials')->where('serial_no', $order->serial_no)->value('tag_no'),
            'lines' => DB::table('str_issue_order_lines as l')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'l.part_number')->where('l.iss_no', $issNo)->orderBy('l.sno')->get(['l.sno', 'l.part_number', 'l.qty_required', 'l.qty_issued', 'p.description', 'p.uom'])]);
    }

    private function unitDc(int $id): object
    {
        $row = DB::table('str_dcs')->find($id);
        abort_unless($row !== null && (int) $row->unit === app(UnitContext::class)->id(), 404);

        return $row;
    }

    public function grn(Grn $grn): View
    {
        abort_unless($grn->unit === app(UnitContext::class)->id(), 404);

        return view('stores::pages.page', ['title' => "GRN {$grn->grn_no}", 'component' => 'stores.grn-view', 'params' => ['grn' => $grn]]);
    }
}
