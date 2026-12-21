<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformAdminSession
{
    private const IDLE_LIMIT_SECONDS = 900;

    private const ABSOLUTE_LIMIT_SECONDS = 28800;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('admin');

        if (! $user) {
            return $next($request);
        }

        $now = now()->timestamp;
        $authenticatedAt = (int) $request->session()->get('platform_admin_authenticated_at', 0);
        $lastActivityAt = (int) $request->session()->get('platform_admin_last_activity_at', 0);

        if (
            ! $authenticatedAt
            || ! $lastActivityAt
            || ($now - $lastActivityAt) > self::IDLE_LIMIT_SECONDS
            || ($now - $authenticatedAt) > self::ABSOLUTE_LIMIT_SECONDS
        ) {
            Auth::guard('admin')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            Log::notice('Platform admin session expired', [
                'user_id' => $user->getKey(),
                'reason' => ! $authenticatedAt || ! $lastActivityAt ? 'missing_session_timestamps' : 'session_timeout',
            ]);

            return redirect()->route('admin.login')->withErrors([
                'email' => 'सुरक्षा के लिए आपका admin session समाप्त हो गया। कृपया फिर से login करें।',
            ]);
        }

        $request->session()->put('platform_admin_last_activity_at', $now);

        return $next($request);
    }
}
