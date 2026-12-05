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
        $this->check($token);
        $event = Event::current();

        return Inertia::render('Wall/Show', [
            'token' => $token,
            'hall' => $event->setting('hall'),
            'initial' => WallData::payload($event),
            'live' => RunOfShow::state($event),
        ]);
    }

    public function data(string $token): JsonResponse
    {
        $this->check($token);

        return response()->json(WallData::payload(Event::current()))->header('Cache-Control', 'no-store');
    }

    private function check(string $token): void
    {
        $expected = (string) config('genalpha.wall_token');
        abort_unless($expected !== '' && hash_equals($expected, $token), 404);
    }
}
