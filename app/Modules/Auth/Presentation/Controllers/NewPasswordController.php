<?php

namespace App\Modules\Auth\Presentation\Controllers;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class NewPasswordController
{
    public function create(Request $request): View
    {
        return view('auth.reset-password', ['request' => $request]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => [
                'required',
                'confirmed',
                function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    $user = \App\Models\User::query()->where('email', $request->input('email'))->first();
                    $minimum = $user?->role === \App\Models\User::ROLE_PLATFORM_OWNER ? 12 : 8;

                    if (! is_string($value) || mb_strlen($value) < $minimum || ! preg_match('/[A-Za-z]/', $value) || ! preg_match('/[0-9]/', $value)) {
                        $fail("The password must be at least {$minimum} characters and contain letters and numbers.");
                    }
                },
            ],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password): void {
                DB::transaction(function () use ($user, $password): void {
                    $user->forceFill([
                        'password' => $password,
                        'must_change_password' => false,
                        'remember_token' => Str::random(60),
                    ])->save();

                    // A password reset invalidates every previously issued mobile/API token.
                    $user->tokens()->delete();

                    // The application uses database sessions by default. Remove every
                    // authenticated browser session for this account as well.
                    if (config('session.driver') === 'database') {
                        DB::connection(config('session.connection'))
                            ->table(config('session.table', 'sessions'))
                            ->where('user_id', $user->getAuthIdentifier())
                            ->delete();
                    }

                    event(new PasswordReset($user));
                });
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', __($status))
            : back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
    }
}
