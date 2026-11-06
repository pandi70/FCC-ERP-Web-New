<?php

namespace Modules\Bom\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\View\View;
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
