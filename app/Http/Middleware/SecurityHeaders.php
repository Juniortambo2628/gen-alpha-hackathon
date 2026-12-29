<?php

namespace App\Http\Middleware;

use App\Support\ContentPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** Baseline browser security headers. The camera stays allowed for this site only (check-in scanner). */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Not while Vite's own development server serves the scripts, from another address.
        $policy = Vite::isRunningHot() ? null : ContentPolicy::header();
        $nonce = $policy ? Vite::useCspNonce() : '';
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=()');
        // The wall may be shown full screen, never framed by another site.
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        if ($policy && str_contains((string) $headers->get('Content-Type', 'text/html'), 'text/html')) {
            $headers->set($policy, ContentPolicy::value($nonce));
        }
        if ($request->isSecure() && app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        // Consent links, passes and certificates must not be indexed.
        if ($request->is('consent/*', 'pass/*', 'wall/*', 'admin*', 'judge*', 'mentor*', 'login')) {
            $headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
