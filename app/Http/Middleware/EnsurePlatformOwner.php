<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('admin');

        abort_unless(
            $user
                && $user->is_active
                && $user->role === User::ROLE_PLATFORM_OWNER
                && $user->shop_id === null
                && $user->hasVerifiedEmail(),
            403,
            'Platform administrator access is required.',
        );

        return $next($request);
    }
}
