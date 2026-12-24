<?php

namespace App\Modules\Auth\Presentation\Controllers;

use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailVerificationController
{
    public function notice(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard'));
        }

        return view('auth.verify-email');
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard'));
        }

        if ($request->user()->markEmailAsVerified()) {
            event(new Verified($request->user()));
        }

        $destination = $request->user()->shop?->subscriptions()->latest('id')->first()?->status === 'expired'
            ? route('subscription.index')
            : route('dashboard');

        return redirect()->intended($destination)
            ->with('status', 'आपका ईमेल पता सफलतापूर्वक सत्यापित हो गया है।');
    }

    public function resend(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard'));
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'सत्यापन ईमेल दोबारा भेज दिया गया है। Mailtrap Inbox जाँचें।');
    }
}
