<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Roadmap v3, J2: dangerous actions (exports, guardian contacts, certificate sends, signing out
 * other devices) need the password again if it was last given more than 15 minutes ago.
 *
 * `confirm.password` on a page or a GET; `confirm.password:download` on a file download, so
 * after confirming the browser goes back to the page it came from and the download starts there.
 */
class ConfirmPassword
{
    public const TTL = 900;

    public static function fresh(Request $request): bool
    {
        return now()->getTimestamp() - (int) $request->session()->get('auth.password_confirmed_at', 0) < self::TTL;
    }

    public function handle(Request $request, Closure $next, ?string $kind = null): Response
    {
        if (self::fresh($request)) {
            return $next($request);
        }

        $back = url()->previous();
        $sameSite = str_starts_with($back, url('/')) && $back !== $request->fullUrl() && ! str_contains($back, '/confirm-password');
        $request->session()->put('confirm', [
            'url' => $request->isMethod('GET') ? $request->fullUrl() : null,
            'kind' => $kind ?: ($request->isMethod('GET') ? 'page' : 'action'),
            'back' => $sameSite ? $back : route($request->user()->homeRoute()),
        ]);

        // A fetch from the page (adding a passkey) gets the address to send the person to instead.
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => 'Confirm your password first.', 'confirm' => route('password.confirm')], 423);
        }

        if ($request->header('X-Inertia') && $request->isMethod('GET')) {
            return Inertia::location(route('password.confirm'));
        }

        return redirect()->route('password.confirm');
    }
}
