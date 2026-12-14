<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureTeamDevice;
use App\Models\BonusEntry;
use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\Rating;
use App\Models\Team;
use App\Models\TeamDevice;
use App\Models\TeamNudge;
use App\Services\Bonus;
use App\Services\Deck;
use App\Services\TeamWorkspace;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MentorController extends Controller
{
    /** Old section links (emails, tasks, bookmarks) from before ROADMAP-V5 A7: new section, and the group to open. */
    private const OLD_SECTIONS = [
        'workspace' => ['now', null], 'ratings' => ['now', null], 'bonus' => ['now', null], 'deck' => ['work', 'deck'],
        'nudge' => ['more', 'nudge'], 'lines' => ['more', 'lines'], 'quickfire' => ['more', 'quickfire'],
    ];

    public function index(Request $request): Response|RedirectResponse
    {
        if ($old = self::OLD_SECTIONS[$request->query('section')] ?? null) {
            return redirect()->route('mentor.index', array_filter([...$request->query(), 'section' => $old[0], 'open' => $old[1]]));
        }
        $event = Event::current();
        $teams = $event->teams()->orderBy('number')->get();
        $own = $request->user()->team_id;
        $teamId = (int) ($request->query('team') ?: $own ?: $teams->first()?->id);
        $team = $teams->firstWhere('id', $teamId);

        return Inertia::render('Mentor/Session', [
            'teams' => $teams->map(fn ($t) => ['id' => $t->id, 'label' => $t->label()]),
            // A mentor placed on a team lands on it and sees no picker (ROADMAP-V5 A7); organisers and unplaced mentors pick.
            'canPickTeam' => ! $own || $request->user()->isOrganiser(),
            'team' => $team ? ['id' => $team->id, 'label' => $team->label(), 'stream' => $team->stream] : null,
            'clauses' => collect($event->setting('clauses'))->map(fn ($label, $key) => compact('key', 'label'))->values(),
            'ratings' => $team ? $team->ratings()->get()->mapWithKeys(fn ($r) => [$r->clause => ['colour' => $r->colour, 'reason' => $r->reason]]) : (object) [],
            'nudges' => collect(config('workspace.nudges'))->map(fn ($text, $key) => compact('key', 'text'))->values(),
            'template' => $team ? Deck::template($team->stream) : null,
            // The questions, with or without teams in the system: a mentor can run the session on paper (owner's request, 13 Dec).
            'questions' => Deck::template($team?->stream ?? config('event.challenge', 'shape')),
            'quickfire' => array_values(config('workspace.lightning_prompts')),
            'workspace' => $team ? TeamWorkspace::state($team, TeamWorkspace::VIEW_MENTOR) : null,
            'lines' => $team ? $team->lines()->latest()->get()->map(fn ($l) => ['id' => $l->id, 'text' => $l->text, 'approved' => $l->approved]) : [],
        ]);
    }

    /** The questions on the hall screen, one step a slide, for teams writing on paper (DECISIONS 106). */
    public function project(): Response
    {
        return Inertia::render('Present/Questions', [
            'template' => Deck::template(config('event.challenge', 'shape')),
            'quickfire' => array_values(config('workspace.lightning_prompts')),
            'back' => '/mentor?section=questions',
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
        // The adult holding the pen: saving counts as confirmed, and bumps the version so team screens refresh.
        $rating = Rating::query()->firstOrNew(['team_id' => $data['team_id'], 'clause' => $data['clause']]);
        $rating->fill([
            'colour' => $data['colour'], 'reason' => $data['reason'] ?? null, 'user_id' => $request->user()->id,
            'version' => ($rating->version ?? 0) + 1, 'confirmed_at' => now(), 'confirmed_by' => $request->user()->id,
        ])->save();

        return back()->with('success', 'Rating saved.');
    }

    /** Read-only mirror of a team's workspace (no author codes). */
    public function workspace(Team $team): JsonResponse
    {
        abort_unless($team->event_id === Event::current()->id, 404);

        return response()->json(TeamWorkspace::state($team, TeamWorkspace::VIEW_MENTOR))->header('Cache-Control', 'no-store');
    }

    /**
     * Opens the team workspace on this mentor's screen (DECISIONS 99): the same page the team sees, where the mentor
     * answers for each teen by code. The screen works only while this mentor stays signed in.
     */
    public function open(Request $request, Team $team): RedirectResponse
    {
        abort_unless($team->event_id === Event::current()->id, 404);
        TeamDevice::findByToken($request->session()->get(EnsureTeamDevice::SESSION_KEY))?->delete();
        [, $token] = TeamDevice::issue($team, null, $request->user());
        $request->session()->put(EnsureTeamDevice::SESSION_KEY, $token);

        return redirect()->route('team.show');
    }

    /**
     * Picks the team's group rep, or clears it (DECISIONS 98). The rep's phone and the team's main screen can then
     * answer for teammates who have no device, credited to their codes. By code, never a name; audited.
     */
    public function rep(Request $request, Team $team): RedirectResponse
    {
        abort_unless($team->event_id === Event::current()->id, 404);
        $data = $request->validate(['code' => ['nullable', 'string', 'max:16']]);
        $teen = null;
        if (! empty($data['code'])) {
            $teen = $team->teens()->where('code', strtoupper(trim($data['code'])))->first();
            if (! $teen) {
                return back()->withErrors(['code' => 'That code is not on this team.']);
            }
        }
        $team->forceFill(['rep_registration_id' => $teen?->id])->save();
        Audit::record('team.rep', 'team '.$team->number, ['rep' => $teen?->code]);

        return back()->with('success', $teen ? "{$teen->code} is now the group rep." : 'No group rep now.');
    }

    /** "Review and confirm": the adult ticks a rating the teens saved. */
    public function confirm(Request $request, Rating $rating): RedirectResponse|JsonResponse
    {
        abort_unless($rating->team?->event_id === Event::current()->id, 404);
        $rating->update(['confirmed_at' => now(), 'confirmed_by' => $request->user()->id]);

        // "What needs you now" confirms in the background, so quick taps are never cancelled (ROADMAP-V5 A7).
        return $request->expectsJson() ? response()->json(['confirmed' => true]) : back()->with('success', 'Rating confirmed.');
    }

    /** Ticks (or unticks) a bonus answer: that is what gives fun points. Mentors and organisers. */
    public function tickBonus(Request $request, BonusEntry $entry): RedirectResponse|JsonResponse
    {
        abort_unless($entry->team?->event_id === Event::current()->id, 404);
        $entry->ticked_at
            ? $entry->update(['ticked_at' => null, 'ticked_by' => null, 'points' => 0])
            : $entry->update(['ticked_at' => now(), 'ticked_by' => $request->user()->id, 'points' => Bonus::pointsFor($entry)]);

        return $request->expectsJson() ? response()->json(['ticked' => (bool) $entry->ticked_at]) : back();
    }

    /** Mentors can only send a fixed nudge to a team's screens: never free text. */
    public function nudge(Request $request): RedirectResponse
    {
        $event = Event::current();
        $data = $request->validate([
            'team_id' => ['required', Rule::exists('teams', 'id')->where('event_id', $event->id)],
            'nudge' => ['required', Rule::in(array_keys(config('workspace.nudges')))],
        ]);
        TeamNudge::create([...$data, 'user_id' => $request->user()->id]);

        return back()->with('success', 'Nudge sent to the team\'s screens.');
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
