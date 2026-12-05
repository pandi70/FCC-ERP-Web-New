<?php

namespace Modules\Bom\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Bom\Services\AssemblyBomService;
use Modules\Bom\Support\BomMasters;

/** Page wrappers: layout + one Livewire component. Permissions are checked in the routes and the components. */
class BomPageController extends Controller
{
    public function list(string $master): View
    {
        abort_unless(BomMasters::exists($master), 404);

        return view('bom::pages.list', ['master' => $master, 'title' => BomMasters::definition($master)['label']]);
    }

    public function show(string $master, int $id): View
    {
        abort_unless(BomMasters::exists($master), 404);

        return view('bom::pages.show', ['master' => $master, 'id' => $id, 'title' => BomMasters::definition($master)['singular']]);
    }

    public function create(string $master): View
    {
        return view('bom::pages.form', ['master' => $master, 'id' => null, 'title' => 'New '.strtolower(BomMasters::definition($master)['singular'])]);
    }

    public function edit(string $master, int $id): View
    {
        return view('bom::pages.form', ['master' => $master, 'id' => $id, 'title' => 'Modify '.strtolower(BomMasters::definition($master)['singular'])]);
    }

    public function specAmendments(): View
    {
        return view('bom::pages.assembly', ['title' => 'Spec Amendment Hold', 'component' => 'bom.spec-amendments', 'params' => []]);
    }

    public function assemblyList(): View
    {
        return view('bom::pages.assembly', ['title' => 'Assembly BOM', 'component' => 'bom.assembly-list', 'params' => []]);
    }

    public function ecoList(): View
    {
        return view('bom::pages.assembly', ['title' => 'Engineering Changes', 'component' => 'bom.eco-list', 'params' => []]);
    }

    public function eco(string $ecoNo): View
    {
        return view('bom::pages.assembly', ['title' => "Engineering Change {$ecoNo}", 'component' => 'bom.eco-form', 'params' => ['ecoNo' => $ecoNo]]);
    }

    public function standardTables(): View
    {
        return view('bom::pages.assembly', ['title' => 'Standard Tables', 'component' => 'bom.standard-tables', 'params' => []]);
    }

    public function trimDesignations(): View
    {
        return view('bom::pages.assembly', ['title' => 'Trim Material Designation', 'component' => 'bom.trim-designations', 'params' => []]);
    }

    public function costBook(): View
    {
        return view('bom::pages.assembly', ['title' => 'Standard Cost Book', 'component' => 'bom.cost-book', 'params' => []]);
    }

    public function dars(): View
    {
        return view('bom::pages.assembly', ['title' => 'Deviation Authorization', 'component' => 'bom.dars', 'params' => []]);
    }

    public function reports(): View
    {
        return view('bom::pages.assembly', ['title' => 'BOM Reports', 'component' => 'bom.reports', 'params' => []]);
    }

    /** Desktop BOM print: the BOM lines, cluster items under their cluster. */
    public function assemblyPrint(string $bomNo): View
    {
        $bom = DB::table('bom_assemblies')->where('bom_no', $bomNo)->first() ?? abort(404);
        $db = DB::class;

        return view('bom::print.assembly', [
            'b' => $bom, 'company' => config('fcc.company'), 'sections' => AssemblyBomService::SECTIONS,
            'lines' => $db::table('bom_assembly_lines as l')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'l.part_number')->where('l.bom_no', $bomNo)->orderBy('l.sno')->get(['l.*', 'p.description', 'p.uom']),
            'clusters' => $db::table('bom_assembly_cluster_lines as c')->leftJoin('bom_part_numbers as p', 'p.part_number', '=', 'c.part_number')->where('c.bom_no', $bomNo)->get(['c.*', 'p.description', 'p.uom'])->groupBy('cluster_no'),
            'serial' => $db::table('mrp_serials')->where('serial_no', $bom->serial_no)->first(),
        ]);
    }

    public function assembly(string $bomNo): View
    {
        return view('bom::pages.assembly', ['title' => "Assembly BOM {$bomNo}", 'component' => 'bom.assembly-form', 'params' => ['bomNo' => $bomNo]]);
    }

    public function approvals(): View
    {
        return view('bom::pages.approvals');
    }

    public function import(): View
    {
        return view('bom::pages.import');
    }
}
