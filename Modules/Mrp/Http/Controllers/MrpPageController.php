<?php

namespace Modules\Mrp\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class MrpPageController extends Controller
{
    public function screen(string $title, string $component): View
    {
        return view('mrp::pages.page', ['title' => $title, 'component' => $component, 'params' => []]);
    }
}
