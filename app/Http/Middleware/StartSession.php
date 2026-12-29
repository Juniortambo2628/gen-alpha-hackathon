<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Session\Middleware\StartSession as Middleware;
use Illuminate\Support\Facades\DB;

/**
 * Laravel writes the whole session back after every request, as it was when that request began. Pages here ask for
 * small things in the background (the bell, team screens, the app manifest), so one of those could undo what the same
 * person saved while it was on its way: the "saved" message, the team a screen belongs to, even signing out. A
 * background read that changes nothing now only marks the session as in use (DECISIONS 149).
 */
class StartSession extends Middleware
{
    protected function handleStatefulRequest(Request $request, $session, Closure $next)
    {
        if (! $this->inBackground($request) || ! $session->getHandler() instanceof DatabaseSessionHandler) {
            return parent::handleStatefulRequest($request, $session, $next);
        }

        $request->setLaravelSession($this->startSession($request, $session));
        $this->collectGarbage($session);
        [$id, $before] = [$session->getId(), $session->all()];

        $response = $next($request);

        if ($session->getId() !== $id || $session->all() !== $before) {
            $this->addCookieToResponse($response, $session);
            $this->saveSession($request);
        } elseif ($this->markInUse($id)) {
            $this->addCookieToResponse($response, $session);
        }

        return $response;
    }

    /** Asked for by a page, not by a person going to one: small updates, the app manifest, a logo. */
    private function inBackground(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->header('X-Inertia')) {
            return false;
        }

        // Browsers say what a request is for; one that does not (Safari before 16.4) still says it wants JSON.
        return $request->wantsJson() || ! in_array($request->header('Sec-Fetch-Mode', 'navigate'), ['navigate', 'nested-navigate'], true);
    }

    /** False when the session is gone: signed out, or given a new id, while this request was on its way. */
    private function markInUse(string $id): bool
    {
        $sessions = DB::connection(config('session.connection'))->table(config('session.table'))->where('id', $id);
        // Asked first: MySQL counts a row that already has this second as not updated.
        if (! $sessions->exists()) {
            return false;
        }
        $sessions->update(['last_activity' => time()]);

        return true;
    }
}
