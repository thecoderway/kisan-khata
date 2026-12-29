<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

final class ShopAppSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Platform Admin has its own stricter, enforced CSP middleware.
        if ($request->is('admin', 'admin/*')) {
            return $next($request);
        }

        // Generate the nonce before rendering so @vite and nonce-bearing inline
        // scripts receive the same per-response value.
        Vite::useCspNonce();
        $nonce = Vite::cspNonce();

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(self), geolocation=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        $scriptSources = ["'self'", "'nonce-{$nonce}'"];
        $styleSources = ["'self'"];
        $fontSources = ["'self'", 'data:'];
        $connectSources = ["'self'"];

        if (app()->environment('local')) {
            $scriptSources[] = 'http://localhost:5173';
            $scriptSources[] = 'http://127.0.0.1:5173';
            $styleSources = array_merge($styleSources, ['http://localhost:5173', 'http://127.0.0.1:5173']);
            $fontSources = array_merge($fontSources, ['http://localhost:5173', 'http://127.0.0.1:5173']);
            $connectSources = array_merge($connectSources, [
                'http://localhost:5173',
                'http://127.0.0.1:5173',
                'ws://localhost:5173',
                'ws://127.0.0.1:5173',
            ]);
        }

        $policy = implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "object-src 'none'",
            'script-src '.implode(' ', $scriptSources),
            "script-src-attr 'none'",
            'style-src '.implode(' ', $styleSources).' \'unsafe-inline\'',
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data: blob:",
            'font-src '.implode(' ', $fontSources),
            'connect-src '.implode(' ', $connectSources),
            "media-src 'self' blob:",
            "worker-src 'self' blob:",
            "manifest-src 'self'",
        ]);

        // Report-Only is intentional for this first rollout: Alpine's current
        // evaluator and any remaining inline scripts must be audited before
        // enforcing a policy that could break shop workflows.
        $response->headers->set('Content-Security-Policy-Report-Only', $policy);

        return $response;
    }
}
