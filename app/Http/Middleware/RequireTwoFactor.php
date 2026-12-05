<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Organisers and the Safeguarding Lead set up two-step sign-in before the dashboard opens (roadmap v3, J3). */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->needsTwoFactor() && ! $user->hasTwoFactor()) {
            return redirect()->route('account')->with('error', 'Set up two-step sign-in to open the dashboard. It takes a minute with an authenticator app.');
        }

        return $next($request);
    }
}
