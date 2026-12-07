<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'max:254', 'email'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        if (! Auth::attemptWhen($credentials, fn (User $user): bool => $user->canAccessWorkshop())) {
            throw ValidationException::withMessages(['email' => 'E-poštni naslov ali geslo ni pravilno.']);
        }

        $request->session()->regenerate();

        $home = route('orders.index');
        if ($request->user()->role === 'serviser') {
            if ($request->session()->get('url.intended') === $home) {
                $request->session()->forget('url.intended');
            }
            $home = route('orders.index', ['serviser' => 'moji']);
        }

        return redirect()->intended($home);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
