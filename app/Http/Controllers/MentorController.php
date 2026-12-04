<?php

namespace App\Http\Controllers;

use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\Rating;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MentorController extends Controller
{
    public function index(Request $request): Response
    {
        $event = Event::current();
        $teams = $event->teams()->orderBy('number')->get();
        $teamId = (int) ($request->query('team') ?: $request->user()->team_id ?: $teams->first()?->id);
        $team = $teams->firstWhere('id', $teamId);

        return Inertia::render('Mentor/Session', [
            'teams' => $teams->map(fn ($t) => ['id' => $t->id, 'label' => $t->label()]),
            'team' => $team ? ['id' => $team->id, 'label' => $team->label(), 'stream' => $team->stream] : null,
            'clauses' => collect($event->setting('clauses'))->map(fn ($label, $key) => compact('key', 'label'))->values(),
            'ratings' => $team ? $team->ratings()->get()->mapWithKeys(fn ($r) => [$r->clause => ['colour' => $r->colour, 'reason' => $r->reason]]) : (object) [],
            'lines' => $team ? $team->lines()->latest()->get()->map(fn ($l) => ['id' => $l->id, 'text' => $l->text, 'approved' => $l->approved]) : [],
        ]);
    }

    public function rate(Request $request): RedirectResponse
    {
        $event = Event::current();
        $data = $request->validate([
            'team_id' => ['required', Rule::exists('teams', 'id')->where('event_id', $event->id)],
            'clause' => ['required', Rule::in(array_keys($event->setting('clauses')))],
            'colour' => ['required', Rule::in(array_keys(Rating::COLOURS))],
            'reason' => ['nullable', 'string', 'max:280'],
        ]);
        Rating::updateOrCreate(
            ['team_id' => $data['team_id'], 'clause' => $data['clause']],
            ['colour' => $data['colour'], 'reason' => $data['reason'] ?? null, 'user_id' => $request->user()->id],
        );

        return back()->with('success', 'Rating saved.');
    }

    public function line(Request $request): RedirectResponse
    {
        $event = Event::current();
        $data = $request->validate([
            'team_id' => ['required', Rule::exists('teams', 'id')->where('event_id', $event->id)],
            'text' => ['required', 'string', 'min:10', 'max:280'],
        ]);
        DeclarationLine::create([...$data, 'approved' => false, 'user_id' => $request->user()->id]);

        return back()->with('success', 'Line sent for approval. It shows on the wall once an organiser approves it.');
    }
}
