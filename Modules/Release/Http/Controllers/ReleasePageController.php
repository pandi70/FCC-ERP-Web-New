<?php

namespace Modules\Release\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class ReleasePageController extends Controller
{
    public function screen(string $title, string $component): View
    {
        return view('release::pages.page', ['title' => $title, 'component' => $component]);
    }
}
