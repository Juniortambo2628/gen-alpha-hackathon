<?php

namespace App\Http\Controllers;

use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Team;
use App\Services\RoomVote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Room-wide votes, from each teen's own pass: 3 dots on the declaration lines and one People's Choice vote.
 * The pass link is the teen's key; there is no login and no free text.
 */
class RoomVoteController extends Controller
{
    public function show(string $token): Response
    {
        $r = $this->voter($token);
        $event = Event::current();
        $states = RoomVote::states($event);
        $mine = RoomVote::myLineVotes($r);

        return Inertia::render('Public/Vote', [
            'token' => $token,
            'code' => $r->code,
            'states' => $states,
            'dots' => (int) config('workspace.votes_per_member', 3),
            'lines' => $states['declaration'] === 'off' ? [] : collect(RoomVote::ranking($event))
                ->map(fn ($l) => [...$l, 'mine' => in_array($l['id'], $mine, true)])
                // While the vote is open, lines keep a fixed order so the ranking does not sway votes.
                ->sortBy($states['declaration'] === 'open' ? 'id' : fn ($l) => -$l['votes'])->values(),
            'myTeamVote' => RoomVote::myTeamVote($event, $r),
            'teams' => $states['peoplesChoice'] === 'off' ? [] : $event->teams()->orderBy('number')->get()
                ->map(fn (Team $t) => ['id' => $t->id, 'label' => $t->label(), 'own' => $t->id === $r->team_id]),
            'winners' => $states['peoplesChoice'] === 'closed' ? RoomVote::peoplesWinners($event) : [],
        ]);
    }

    public function line(string $token, DeclarationLine $line): RedirectResponse
    {
        RoomVote::toggleLine(Event::current(), $this->voter($token), $line);

        return back();
    }

    public function team(Request $request, string $token): RedirectResponse
    {
        $event = Event::current();
        $data = $request->validate(['team_id' => ['required', 'integer']]);
        RoomVote::voteTeam($event, $this->voter($token), Team::query()->where('event_id', $event->id)->findOrFail($data['team_id']));

        return back()->with('success', 'Vote saved. You can change it until voting closes.');
    }

    private function voter(string $token): Registration
    {
        $r = Registration::query()->where('qr_token', $token)->first();
        abort_unless($r && RoomVote::canVote($r), 404);

        return $r;
    }
}
