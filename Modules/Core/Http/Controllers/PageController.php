<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\View\View;
use Modules\Core\Models\Customer;

/**
 * Thin page wrappers: each page is the common layout plus one Livewire component.
 * Permission checks happen in the routes and again inside each component.
 */
class PageController extends Controller
{
    public function customers(): View
    {
        return view('core::pages.customers');
    }

    public function customerCreate(): View
    {
        return view('core::pages.customer-form', ['customer' => null]);
    }

    public function customerEdit(Customer $customer): View
    {
        return view('core::pages.customer-form', ['customer' => $customer]);
    }

    public function lookups(): View
    {
        return view('core::pages.lookups');
    }

    public function users(): View
    {
        return view('core::pages.users');
    }

    public function userCreate(): View
    {
        return view('core::pages.user-form', ['user' => null]);
    }

    public function userEdit(User $user): View
    {
        return view('core::pages.user-form', ['user' => $user]);
    }

    public function roles(): View
    {
        return view('core::pages.roles');
    }
}
