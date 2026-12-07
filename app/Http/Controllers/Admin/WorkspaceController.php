<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Team;
use App\Services\Deck;
use App\Services\TeamWorkspace;
use App\Support\Audit;
use App\Support\WordFilter;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Organisers: a read-only view of each team's workspace (replaces walking the room with a clipboard). */
class WorkspaceController extends Controller
{
    private function check(Team $team): void
    {
        abort_unless($team->event_id === Event::current()->id, 404);
    }

    public function show(Team $team): Response
    {
        $this->check($team);

        return Inertia::render('Admin/TeamWorkspace', [
            'initial' => TeamWorkspace::state($team, TeamWorkspace::VIEW_ORGANISER),
            'joinCode' => $team->joinCode(),
            'joinUrl' => route('team.join', ['code' => $team->joinCode()]),
            'devices' => $team->devices()->with('registration:id,code')->get()->map(fn ($d) => [
                'id' => $d->id,
                'who' => $d->displayCode(),
                'lastSeen' => $d->last_seen_at?->format('H:i'),
            ]),
            'flagLabels' => WordFilter::LABELS,
            'template' => Deck::template($team->stream),
            // For the team picker on the floating toolbar.
            'teams' => Event::current()->teams()->orderBy('number')->get()->map(fn ($t) => ['id' => $t->id, 'label' => $t->label()]),
        ]);
    }

    public function state(Team $team): JsonResponse
    {
        $this->check($team);

        return response()->json(TeamWorkspace::state($team, TeamWorkspace::VIEW_ORGANISER))->header('Cache-Control', 'no-store');
    }

    /** The QR for the team's table: it opens /join with the code filled in. */
    public function qr(Team $team): \Illuminate\Http\Response
    {
        $this->check($team);
        $result = (new Builder(writer: new SvgWriter, data: route('team.join', ['code' => $team->joinCode()]), size: 280, margin: 8))->build();

        return response($result->getString(), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'private, max-age=600']);
    }

    /** Signs every screen and phone out of the team (for example a lost phone). They join again with the code or pass. */
    public function resetDevices(Team $team): RedirectResponse
    {
        $this->check($team);
        $n = $team->devices()->count();
        $team->devices()->delete();
        $team->forceFill(['join_code' => null])->save(); // a new code, so an old photo of the card stops working
        Audit::record('team.devices_reset', 'team '.$team->number, ['screens' => $n]);

        return back()->with('success', "Signed out {$n} screens. The team has a new join code.");
    }
}
