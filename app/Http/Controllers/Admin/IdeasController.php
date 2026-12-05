<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Team;
use App\Services\IdeasPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Lawyers Hub fills in the State Department's response to each team's idea, then publishes /ideas. */
class IdeasController extends Controller
{
    public function edit(): Response
    {
        $event = Event::current();

        return Inertia::render('Admin/Ideas', [
            'teams' => IdeasPage::teams($event),
            'published' => IdeasPage::published($event),
            'feedbackDate' => Carbon::parse($event->setting('feedback_date'))->format('j F Y'),
        ]);
    }

    public function respond(Request $request, Team $team): RedirectResponse
    {
        abort_unless($team->event_id === Event::current()->id, 404);
        $text = trim((string) $request->validate(['response' => ['nullable', 'string', 'max:1500']])['response']);
        $team->update(['ideas_response' => $text ?: null, 'ideas_response_at' => $text ? ($team->ideas_response_at ?? now()) : null]);

        return back()->with('success', "Response saved for {$team->label()}.");
    }

    public function publish(Request $request): RedirectResponse
    {
        $on = (bool) $request->validate(['published' => ['required', 'boolean']])['published'];
        IdeasPage::setPublished(Event::current(), $on);

        return back()->with('success', $on ? 'The ideas page is public.' : 'The ideas page is hidden.');
    }
}
