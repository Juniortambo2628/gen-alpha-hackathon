<?php

namespace App\Http\Middleware;

use App\Models\Event;
use App\Support\Hosts;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Which event a request is about (ROADMAP-V5 B1, DECISIONS 118): the one this browser chose, through an /e/{slug}
 * link or a pass, or else the install's own. A save from a tab that still shows another event is refused, so it can
 * never land in the wrong event: Inertia reloads the page, a JSON call gets a 409 with a message.
 */
class CurrentEvent
{
    public const HEADER = 'X-Hatua-Event';

    /** Signing in, and what the browser needs for it: open on an organisation's address before anything is published. */
    private const SIGN_IN = ['login', 'logout', 'passkeys/*', 'two-factor-challenge*', 'staff/welcome*', 'staff/invitation/*', 'email/verify*',
        'confirm-password', 'account', 'account/*', 'manifest.webmanifest', 'brand-files/*', '_domains/*', 'e/*', 'up'];

    public function handle(Request $request, Closure $next): Response
    {
        Event::forgetCurrent();
        // An organisation's own address serves its events only (DECISIONS 124); any other address, as before.
        Hosts::forget();
        Event::within(Hosts::organisation($request->getHost()));
        $id = $request->hasSession() ? $request->session()->get(Event::SESSION_KEY) : null;
        $chosen = $id ? Event::query()->find($id) : null;
        if ($id && ! $chosen) {
            $request->session()->forget(Event::SESSION_KEY); // the event is gone: back to the install's own
        }
        // A draft the browser chose stays chosen, but only its organisation's staff see it (DECISIONS 125).
        if ($chosen && Event::allowedHere($chosen) && $chosen->openableBy($request->user())) {
            Event::use($chosen);
        } elseif (Event::withinOrganisation() && ! $request->is(...self::SIGN_IN)) {
            // An organisation whose events are all drafts: its address shows nothing to the public yet. Its staff
            // still sign in there (DECISIONS 125).
            $home = Event::current();
            abort_unless($home->openableBy($request->user()), 404);
        }

        $tab = (string) $request->headers->get(self::HEADER, '');
        if ($tab !== '' && ! $request->isMethodSafe() && $tab !== Event::current()->slug) {
            $message = 'This tab shows another event than the one this browser has open now. Reload the page, then try again.';
            if ($request->header('X-Inertia')) {
                $back = $request->headers->get('referer');

                return Inertia::location($back && str_starts_with($back, $request->getSchemeAndHttpHost()) ? $back : url('/'));
            }

            return response()->json(['message' => $message], 409);
        }

        return $next($request);
    }
}
