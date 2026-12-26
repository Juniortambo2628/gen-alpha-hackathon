<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\RunOfShow;
use App\Services\WallData;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class WallController extends Controller
{
    public function show(string $token): Response
    {
        $event = $this->event($token);

        return Inertia::render('Wall/Show', [
            'token' => $token,
            'hall' => $event->setting('hall'),
            'initial' => WallData::payload($event),
            'live' => RunOfShow::state($event),
        ]);
    }

    public function data(string $token): JsonResponse
    {
        return response()->json(WallData::payload($this->event($token)))->header('Cache-Control', 'no-store');
    }

    /** Each event has a wall link of its own (DECISIONS 134): the link says which wall, not what the browser had open. */
    private function event(string $token): Event
    {
        $event = Event::query()->where('wall_token', $token)->first();
        // The database may match without regard to case; the link must be exact.
        abort_unless($event && hash_equals((string) $event->wall_token, $token) && Event::allowedHere($event), 404);
        Event::use($event);

        return $event;
    }
}
