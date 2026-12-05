<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\RunOfShow;
use Illuminate\Http\JsonResponse;

/** GET /live/state: polled by every screen every few seconds. Tiny, no session, no personal data. */
class LiveController extends Controller
{
    public function state(): JsonResponse
    {
        return response()->json(RunOfShow::state(Event::current()))
            ->header('Cache-Control', 'public, max-age=2');
    }
}
