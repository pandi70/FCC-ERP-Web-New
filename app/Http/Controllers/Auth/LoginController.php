<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\UnitContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(private UnitContext $units) {}

    public function show(): View
    {
        return view('auth.login', ['units' => $this->units->all()]);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
            'unit' => ['required', 'integer', Rule::in(array_keys($this->units->all()))],
        ]);

        $throttleKey = Str::lower($data['username']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'username' => "Too many login attempts. Try again in {$seconds} seconds.",
            ]);
        }

        $credentials = ['username' => $data['username'], 'password' => $data['password'], 'is_active' => true];

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);
            activity('auth')->withProperties(['username' => $data['username'], 'ip' => $request->ip()])->log('Login failed');

            throw ValidationException::withMessages([
                'username' => 'Username or password is incorrect, or the account is disabled.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $this->units->set((int) $data['unit']);

        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        activity('auth')->causedBy($user)->withProperties(['unit' => (int) $data['unit'], 'ip' => $request->ip()])->log('Logged in');

        return redirect()->intended(route('home'));
    }

    public function logout(Request $request): RedirectResponse
    {
        if ($request->user() !== null) {
            activity('auth')->causedBy($request->user())->log('Logged out');
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
