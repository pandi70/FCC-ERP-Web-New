<?php

namespace App\Http\Middleware;

use App\Support\UnitContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs out users who were deactivated after logging in, and makes sure every
 * request knows which unit the user is working in.
 */
class EnsureActiveUserAndUnit
{
    public function __construct(private UnitContext $units) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['username' => 'Your account is disabled.']);
        }

        if ($user !== null && $this->units->id() === null) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['unit' => 'Please choose your unit.']);
        }

        return $next($request);
    }
}
