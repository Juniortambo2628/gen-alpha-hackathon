<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** A login switched off on the Staff accounts page is signed out on its next request, wherever it is (DECISIONS 89). */
class BlockDisabledStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isDisabled()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                abort(401, 'This login is switched off.');
            }

            return redirect()->route('login')->with('error', 'This login is switched off. Ask an organiser if you need it back.');
        }

        return $next($request);
    }
}
