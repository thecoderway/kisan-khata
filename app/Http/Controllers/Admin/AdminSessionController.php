<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Notifications\Admin\PlatformAdminLoginOtpNotification;
use App\Support\PlatformAdminAudit;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class AdminSessionController
{
    private const CHALLENGE_SESSION_KEY = 'platform_admin_otp_challenge';

    public function create(Request $request): View|RedirectResponse
    {
        if ($request->user('admin')) {
            return redirect()->route('admin.shops.index');
        }

        if ($request->session()->has(self::CHALLENGE_SESSION_KEY)) {
            return redirect()->route('admin.otp.create');
        }

        return view('admin.auth.login');
    }

    public function store(Request $request, RateLimiter $limiter): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        $account = Str::transliterate(Str::lower(trim((string) $credentials['email'])));
        $accountKey = 'platform-admin:login:account:'.hash('sha256', $account);
        $ipKey = 'platform-admin:login:ip:'.hash('sha256', (string) $request->ip());
        $issueAccountKey = 'platform-admin:otp:issue:account:'.hash('sha256', $account);
        $issueIpKey = 'platform-admin:otp:issue:ip:'.hash('sha256', (string) $request->ip());

        if ($limiter->tooManyAttempts($accountKey, 5) || $limiter->tooManyAttempts($ipKey, 20)) {
            throw ValidationException::withMessages([
                'email' => 'बहुत बार प्रयास किया गया। कृपया कुछ देर बाद दोबारा प्रयास करें।',
            ]);
        }

        $provider = auth('admin')->getProvider();
        $user = $provider->retrieveByCredentials(['email' => $credentials['email']]);
        $validPassword = $user && $provider->validateCredentials($user, ['password' => $credentials['password']]);

        if (! $validPassword || ! $user->is_active || $user->role !== User::ROLE_PLATFORM_OWNER || ! $user->hasVerifiedEmail() || $user->shop_id !== null) {
            $limiter->hit($accountKey, 300);
            $limiter->hit($ipKey, 60);
            PlatformAdminAudit::record($request, 'login.rejected', $user?->getKey(), ['account_hash' => hash('sha256', $account)]);
            Log::notice('Platform admin login rejected', [
                'account_hash' => hash('sha256', $account),
                'ip_hash' => hash('sha256', (string) $request->ip()),
            ]);

            throw ValidationException::withMessages([
                'email' => 'ईमेल या पासवर्ड सही नहीं है, या खाता उपलब्ध नहीं है।',
            ]);
        }

        if ($limiter->tooManyAttempts($issueAccountKey, 3) || $limiter->tooManyAttempts($issueIpKey, 10)) {
            throw ValidationException::withMessages([
                'email' => 'OTP भेजने की सीमा पूरी हो गई है। कृपया कुछ देर बाद प्रयास करें।',
            ]);
        }

        // Consume the issuance budget before delivery to prevent concurrent OTP floods.
        $limiter->hit($issueAccountKey, 600);
        $limiter->hit($issueIpKey, 600);
        $this->invalidatePendingChallenge($request);
        DB::table('platform_admin_login_challenges')
            ->where('user_id', $user->getKey())
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now(), 'updated_at' => now()]);

        $code = (string) random_int(100000, 999999);
        $challengeId = (string) Str::uuid();
        $now = now();

        DB::table('platform_admin_login_challenges')->insert([
            'id' => $challengeId,
            'user_id' => $user->getKey(),
            'code_hash' => $this->otpDigest($challengeId, $code),
            'attempts' => 0,
            'resend_count' => 0,
            'sent_at' => $now,
            'expires_at' => $now->copy()->addMinutes(5),
            'ip_hash' => hash('sha256', (string) $request->ip()),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        try {
            $user->notify(new PlatformAdminLoginOtpNotification($code));
        } catch (Throwable $exception) {
            DB::table('platform_admin_login_challenges')->where('id', $challengeId)->delete();
            Log::error('Platform admin OTP delivery failed', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            throw ValidationException::withMessages([
                'email' => 'सुरक्षा कोड भेजा नहीं जा सका। कृपया थोड़ी देर बाद पुनः प्रयास करें।',
            ]);
        }

        $limiter->clear($accountKey);
        $request->session()->regenerate();
        $request->session()->put(self::CHALLENGE_SESSION_KEY, $challengeId);

        PlatformAdminAudit::record($request, 'login.otp_issued', $user->getKey());
        Log::info('Platform admin OTP issued', [
            'user_id' => $user->getKey(),
            'ip_hash' => hash('sha256', (string) $request->ip()),
        ]);

        return redirect()->route('admin.otp.create');
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        if ($request->user('admin')) {
            return redirect()->route('admin.shops.index');
        }

        $challengeId = $request->session()->get(self::CHALLENGE_SESSION_KEY);
        $challenge = $challengeId
            ? DB::table('platform_admin_login_challenges')->where('id', $challengeId)->first()
            : null;

        if (! $challenge || $challenge->consumed_at || now()->greaterThanOrEqualTo($challenge->expires_at) || $challenge->attempts >= 5) {
            $this->invalidatePendingChallenge($request);

            return redirect()->route('admin.login')->withErrors([
                'email' => 'सत्यापन सत्र समाप्त हो गया। कृपया फिर से login करें।',
            ]);
        }

        return view('admin.auth.otp');
    }

    public function verify(Request $request, RateLimiter $limiter): RedirectResponse
    {
        $validated = $request->validate(['code' => ['required', 'digits:6']]);
        $challengeId = $request->session()->get(self::CHALLENGE_SESSION_KEY);

        if (! $challengeId) {
            return redirect()->route('admin.login');
        }

        $ipKey = 'platform-admin:otp:ip:'.hash('sha256', (string) $request->ip());
        if ($limiter->tooManyAttempts($ipKey, 20)) {
            throw ValidationException::withMessages([
                'code' => 'बहुत बार प्रयास किया गया। कुछ देर बाद दोबारा कोशिश करें।',
            ]);
        }

        $result = DB::transaction(function () use ($challengeId, $validated, $request): string {
            $challenge = DB::table('platform_admin_login_challenges')
                ->where('id', $challengeId)
                ->lockForUpdate()
                ->first();

            if (! $challenge || $challenge->consumed_at || now()->greaterThanOrEqualTo($challenge->expires_at) || $challenge->attempts >= 5) {
                return 'expired';
            }

            if (! hash_equals($challenge->code_hash, $this->otpDigest($challengeId, $validated['code']))) {
                DB::table('platform_admin_login_challenges')->where('id', $challengeId)->increment('attempts', 1, ['updated_at' => now()]);

                return 'invalid';
            }

            $user = User::query()->find($challenge->user_id);
            if (! $user || ! $user->is_active || $user->role !== User::ROLE_PLATFORM_OWNER || $user->shop_id !== null || ! $user->hasVerifiedEmail()) {
                DB::table('platform_admin_login_challenges')->where('id', $challengeId)->update([
                    'consumed_at' => now(),
                    'updated_at' => now(),
                ]);

                return 'expired';
            }

            DB::table('platform_admin_login_challenges')->where('id', $challengeId)->update([
                'consumed_at' => now(),
                'updated_at' => now(),
            ]);
            $request->attributes->set('verified_platform_admin_id', $user->getKey());

            return 'valid';
        });

        if ($result !== 'valid') {
            $limiter->hit($ipKey, 300);

            if ($result === 'invalid') {
                throw ValidationException::withMessages([
                    'code' => 'OTP सही नहीं है। अधिकतम 5 प्रयास उपलब्ध हैं।',
                ]);
            }

            $this->invalidatePendingChallenge($request);

            return redirect()->route('admin.login')->withErrors([
                'email' => 'OTP समाप्त हो गया। कृपया फिर से login करें।',
            ]);
        }

        $user = User::query()->findOrFail($request->attributes->get('verified_platform_admin_id'));
        auth('admin')->login($user, false);
        $request->session()->regenerate();
        $authenticatedAt = now()->timestamp;
        $request->session()->put('platform_admin_authenticated_at', $authenticatedAt);
        $request->session()->put('platform_admin_last_activity_at', $authenticatedAt);
        $request->session()->forget(self::CHALLENGE_SESSION_KEY);
        $limiter->clear($ipKey);

        PlatformAdminAudit::record($request, 'login.succeeded', $user->getKey(), ['method' => 'email_otp']);
        Log::info('Platform admin authenticated with email OTP', [
            'user_id' => $user->getKey(),
            'ip_hash' => hash('sha256', (string) $request->ip()),
        ]);

        return redirect()->intended(route('admin.shops.index'));
    }

    public function resend(Request $request, RateLimiter $limiter): RedirectResponse
    {
        $challengeId = $request->session()->get(self::CHALLENGE_SESSION_KEY);
        $challenge = $challengeId
            ? DB::table('platform_admin_login_challenges')->where('id', $challengeId)->first()
            : null;

        if (! $challenge || $challenge->consumed_at || now()->greaterThanOrEqualTo($challenge->expires_at) || $challenge->attempts >= 5) {
            $this->invalidatePendingChallenge($request);

            return redirect()->route('admin.login')->withErrors([
                'email' => 'सत्यापन सत्र समाप्त हो गया। कृपया फिर से login करें।',
            ]);
        }

        $ipKey = 'platform-admin:otp:resend:ip:'.hash('sha256', (string) $request->ip());
        $userKey = 'platform-admin:otp:resend:user:'.$challenge->user_id;

        if ($limiter->tooManyAttempts($ipKey, 10) || $limiter->tooManyAttempts($userKey, 3)) {
            throw ValidationException::withMessages([
                'code' => 'नया OTP भेजने की सीमा पूरी हो गई है। बाद में प्रयास करें।',
            ]);
        }

        if (now()->diffInSeconds($challenge->sent_at) < 60) {
            throw ValidationException::withMessages([
                'code' => 'नया OTP भेजने से पहले 60 सेकंड प्रतीक्षा करें।',
            ]);
        }

        $user = User::query()->find($challenge->user_id);
        if (! $user || ! $user->is_active || $user->role !== User::ROLE_PLATFORM_OWNER || $user->shop_id !== null || ! $user->hasVerifiedEmail()) {
            $this->invalidatePendingChallenge($request);

            return redirect()->route('admin.login');
        }

        $code = (string) random_int(100000, 999999);
        $now = now();

        $updated = DB::table('platform_admin_login_challenges')
            ->where('id', $challengeId)
            ->whereNull('consumed_at')
            ->where('resend_count', '<', 3)
            ->update([
                'code_hash' => $this->otpDigest($challengeId, $code),
                'attempts' => 0,
                'resend_count' => DB::raw('resend_count + 1'),
                'sent_at' => $now,
                'expires_at' => $now->copy()->addMinutes(5),
                'updated_at' => $now,
            ]);

        if (! $updated) {
            $this->invalidatePendingChallenge($request);

            return redirect()->route('admin.login');
        }

        try {
            $user->notify(new PlatformAdminLoginOtpNotification($code));
        } catch (Throwable $exception) {
            DB::table('platform_admin_login_challenges')->where('id', $challengeId)->whereNull('consumed_at')->update([
                'consumed_at' => now(),
                'updated_at' => now(),
            ]);
            $request->session()->forget(self::CHALLENGE_SESSION_KEY);
            Log::error('Platform admin OTP resend failed', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            throw ValidationException::withMessages([
                'code' => 'OTP भेजा नहीं जा सका। कृपया फिर से login करें।',
            ]);
        }

        $limiter->hit($ipKey, 3600);
        $limiter->hit($userKey, 3600);

        PlatformAdminAudit::record($request, 'login.otp_resent', $user->getKey());
        Log::info('Platform admin OTP resent', [
            'user_id' => $user->getKey(),
            'ip_hash' => hash('sha256', (string) $request->ip()),
        ]);

        return redirect()->route('admin.otp.create')->with('status', 'नया OTP भेज दिया गया है।');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->invalidatePendingChallenge($request);

        return redirect()->route('admin.login');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $userId = $request->user('admin')?->getKey();
        auth('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        PlatformAdminAudit::record($request, 'logout.succeeded', $userId);
        Log::info('Platform admin logged out', ['user_id' => $userId]);

        return redirect()->route('admin.login');
    }

    private function otpDigest(string $challengeId, string $code): string
    {
        return hash_hmac('sha256', $challengeId.'|'.$code, (string) config('app.key'));
    }

    private function invalidatePendingChallenge(Request $request): void
    {
        $challengeId = $request->session()->pull(self::CHALLENGE_SESSION_KEY);

        if ($challengeId) {
            DB::table('platform_admin_login_challenges')
                ->where('id', $challengeId)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now(), 'updated_at' => now()]);
        }
    }
}
