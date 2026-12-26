<?php

namespace App\Http\Middleware;

use App\Models\Event;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The public sign-up forms close when the event is over (DECISIONS 133), so nobody's details arrive for nothing. */
class RegistrationOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        $event = Event::current();
        if (! $event->registrationClosed()) {
            return $next($request);
        }
        if (! $request->isMethodSafe()) {
            // A form left open in a tab: nothing is saved, and the page now says why.
            return redirect()->to($request->is('kiosk/*') ? '/kiosk' : $request->path(), 303);
        }

        return Inertia::render('Public/RegistrationClosed', ['eventName' => $event->setting('name')])->toResponse($request);
    }
}
