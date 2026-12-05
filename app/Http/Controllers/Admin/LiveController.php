<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\LiveState;
use App\Services\RunOfShow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The organiser's control panel for the shared clock. */
class LiveController extends Controller
{
    public function show(): Response
    {
        $event = Event::current();

        return Inertia::render('Admin/Live', [
            'phases' => $event->phases(),
            'state' => RunOfShow::state($event),
        ]);
    }

    public function control(string $action): RedirectResponse
    {
        validator(['action' => $action], ['action' => ['required', Rule::in(LiveState::ACTIONS)]])->validate();
        $event = Event::current();
        $ok = LiveState::for($event)->apply($action, count($event->phases()));

        return $ok ? back() : back()->with('error', 'That control does nothing right now.');
    }
}
