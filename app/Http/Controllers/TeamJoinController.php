<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureTeamDevice;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Team;
use App\Models\TeamDevice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Joining a team workspace. No accounts: a team join code for the main screen, or the teen's own pass. */
class TeamJoinController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if (EnsureTeamDevice::resolve($request)) {
            return redirect()->route('team.show');
        }

        return Inertia::render('Team/Join', ['code' => Team::normaliseJoinCode((string) $request->query('code', ''))]);
    }

    /** The team's main screen joins with the 6-character code from the Teams page. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['join_code' => ['required', 'string', 'max:12'], 'pass' => ['nullable', 'string', 'max:64']]);
        $team = Event::current()->teams()->where('join_code', Team::normaliseJoinCode($data['join_code']))->first();
        if (! $team) {
            throw ValidationException::withMessages(['join_code' => 'That code is not right. Check the code on your team card.']);
        }
        $registration = null;
        if (! empty($data['pass'])) {
            // A pass only ever joins its own team.
            $registration = $this->teenFromPass($data['pass']);
            if ($registration->team_id !== $team->id) {
                throw ValidationException::withMessages(['join_code' => 'This pass is not on that team. Ask an organiser which team you are in.']);
            }
        }

        return $this->join($request, $team, $registration);
    }

    /** A teen's phone: the button on their pass joins the team they were drawn into, and only that one. */
    public function fromPass(Request $request, string $token): RedirectResponse
    {
        $registration = $this->teenFromPass($token);

        return $this->join($request, $registration->team, $registration);
    }

    public function leave(Request $request): RedirectResponse
    {
        TeamDevice::findByToken($request->session()->get(EnsureTeamDevice::SESSION_KEY))?->delete();
        $request->session()->forget(EnsureTeamDevice::SESSION_KEY);

        return redirect()->route('team.join')->with('success', 'This screen has left the team.');
    }

    private function teenFromPass(string $token): Registration
    {
        $registration = Registration::query()->where('qr_token', $token)->where('event_id', Event::current()->id)->first();
        if (! $registration || ! $registration->isTeen() || $registration->status !== 'checked_in' || ! $registration->team_id) {
            throw ValidationException::withMessages(['join_code' => 'This pass can join a team once it is checked in and the teams are drawn.']);
        }

        return $registration;
    }

    private function join(Request $request, Team $team, ?Registration $registration): RedirectResponse
    {
        TeamDevice::findByToken($request->session()->get(EnsureTeamDevice::SESSION_KEY))?->delete();
        [, $token] = TeamDevice::issue($team, $registration);
        $request->session()->regenerate();
        $request->session()->put(EnsureTeamDevice::SESSION_KEY, $token);

        return redirect()->route('team.show');
    }
}
