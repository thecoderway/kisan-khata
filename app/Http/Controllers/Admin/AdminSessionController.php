<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminSessionController
{
    public function create(): View|RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.shops.index');
        }

        return view('admin.auth.login');
    }

    public function store(Request $request, RateLimiter $limiter): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $account = Str::transliterate(Str::lower(trim((string) $credentials['email'])));
        $key = 'platform-admin:login:'.hash('sha256', $account);

        if ($limiter->tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'बहुत बार प्रयास किया गया। कृपया एक मिनट बाद दोबारा प्रयास करें।',
            ]);
        }

        if (! Auth::guard('admin')->attempt($credentials, false)) {
            $limiter->hit($key, 60);
            throw ValidationException::withMessages([
                'email' => 'ईमेल या पासवर्ड सही नहीं है।',
            ]);
        }

        $user = $request->user('admin');

        if (! $user->is_active || $user->role !== User::ROLE_PLATFORM_OWNER || ! $user->hasVerifiedEmail()) {
            Auth::guard('admin')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $limiter->hit($key, 60);

            throw ValidationException::withMessages([
                'email' => 'इस खाते को Platform Admin access नहीं है।',
            ]);
        }

        $limiter->clear($key);
        $request->session()->regenerate();

        return redirect()->route('admin.shops.index');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
