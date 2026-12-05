<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every staff login confirms its email address before anything else opens, then sets up two-step
 * sign-in (roadmap v3, J3). REQUIRE_EMAIL_VERIFICATION=false in the server .env turns this off.
 */
class RequireVerifiedEmail
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! config('genalpha.require_email_verification') || $user->hasVerifiedEmail()) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            abort(403, 'Confirm your email address first.');
        }

        return redirect()->guest(route('verification.notice'));
    }
}
