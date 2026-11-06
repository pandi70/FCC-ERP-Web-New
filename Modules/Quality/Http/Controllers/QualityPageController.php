<?php

namespace Modules\Quality\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Quality\Services\CocService;
use Modules\Stores\Models\Grn;

class QualityPageController extends Controller
{
    public function screen(string $title, string $component): View
    {
        return view('quality::pages.page', ['title' => $title, 'component' => $component, 'params' => []]);
    }

    public function inspection(Grn $grn): View
    {
        abort_unless($grn->unit === app(UnitContext::class)->id(), 404);

        return view('quality::pages.page', ['title' => "Goods Acceptance Note {$grn->grn_no}", 'component' => 'quality.inspection-form', 'params' => ['grn' => $grn]]);
    }

    public function cocPrint(int $coc): View
    {
        $row = DB::table('qc_cocs')->where('id', $coc)->where('unit', app(UnitContext::class)->id())->first();
        abort_if($row === null, 404);
        $lines = DB::table('qc_coc_lines as l')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'l.part_number')->where('l.coc_id', $row->id)->orderBy('l.sno')->get(['l.*', 'p.description']);

        return view('quality::print.coc', ['coc' => $row, 'lines' => $lines, 'company' => config('fcc.company'), 'type' => CocService::TYPES[$row->coc_type] ?? '', 'by' => $row->created_by_code]);
    }

    public function lineRejection(int $lr): View
    {
        $row = DB::table('str_line_rejections')->where('id', $lr)->where('unit', app(UnitContext::class)->id())->first();
        abort_if($row === null, 404);

        return view('quality::pages.page', ['title' => "Line Rejection {$row->lr_no}", 'component' => 'quality.line-rejection-form', 'params' => ['lrId' => $row->id]]);
    }
}
