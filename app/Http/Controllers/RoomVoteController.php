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
    public function show(Request $request, string $token): Response
    {
        $rep = $this->voter($token);
        $r = $this->target($request, $rep);
        $event = Event::current();
        $states = RoomVote::states($event);
        $mine = RoomVote::myLineVotes($r);

        return Inertia::render('Public/Vote', [
            'token' => $token,
            'code' => $rep->code,
            'forCode' => $r->is($rep) ? null : $r->code,
            // The group rep votes for teammates without a phone (DECISIONS 97): their codes, never names.
            'teammates' => $this->isRep($rep) ? Team::find($rep->team_id)->teens()->where('status', 'checked_in')->whereKeyNot($rep->id)->orderBy('code')->pluck('code') : [],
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

    public function line(Request $request, string $token, DeclarationLine $line): RedirectResponse
    {
        RoomVote::toggleLine(Event::current(), $this->target($request, $this->voter($token)), $line);

        return back();
    }

    public function team(Request $request, string $token): RedirectResponse
    {
        $event = Event::current();
        $data = $request->validate(['team_id' => ['required', 'integer']]);
        RoomVote::voteTeam($event, $this->target($request, $this->voter($token)), Team::query()->where('event_id', $event->id)->findOrFail($data['team_id']));

        return back()->with('success', 'Vote saved. You can change it until voting closes.');
    }

    private function isRep(Registration $r): bool
    {
        return $r->isTeen() && $r->team_id !== null && Team::query()->whereKey($r->team_id)->where('rep_registration_id', $r->id)->exists();
    }

    /** Who the vote is for: the pass holder, or (`for`, a code) a teammate their group rep votes for. */
    private function target(Request $request, Registration $voter): Registration
    {
        $code = $request->input('for', $request->query('for'));
        if (! is_string($code) || $code === '' || strtoupper($code) === $voter->code) {
            return $voter;
        }
        abort_unless($this->isRep($voter), 403, 'Only the group rep can vote for a teammate.');
        $teen = Registration::query()->where('team_id', $voter->team_id)->where('role', 'teen')->where('code', strtoupper(trim($code)))->first();
        abort_unless($teen && RoomVote::canVote($teen), 404);

        return $teen;
    }

    private function voter(string $token): Registration
    {
        $r = Registration::query()->where('qr_token', $token)->first();
        abort_unless($r && RoomVote::canVote($r), 404);

        return $r;
    }
}
