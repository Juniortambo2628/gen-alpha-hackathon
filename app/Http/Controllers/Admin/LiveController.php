<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BonusEntry;
use App\Models\DeclarationVote;
use App\Models\Event;
use App\Models\LightningRound;
use App\Models\LiveState;
use App\Services\RoomVote;
use App\Services\RunOfShow;
use App\Support\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'prompts' => collect(config('workspace.lightning_prompts'))->map(fn ($text, $key) => compact('key', 'text'))->values(),
            'lightning' => self::lightning($event),
            'votes' => self::votesData($event),
        ]);
    }

    public static function votesData(Event $event): array
    {
        return [
            ...RoomVote::states($event),
            'lines' => array_slice(RoomVote::ranking($event), 0, 12),
            'tally' => RoomVote::peoplesTally($event),
            'remixes' => RoomVote::allRemixes($event),
        ];
    }

    /** Opens or closes a room-wide vote (declaration dots or People's Choice). */
    public function votes(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vote' => ['required', Rule::in(['declaration', 'peoples_choice'])],
            'state' => ['required', Rule::in(RoomVote::STATES)],
        ]);
        $live = LiveState::for(Event::current());
        $live->update([$data['vote'] === 'declaration' ? 'declaration_vote' : 'peoples_choice' => $data['state']]);
        $what = $data['vote'] === 'declaration' ? 'Declaration vote' : "People's Choice";

        return back()->with('success', "$what is now {$data['state']}.");
    }

    /** The Toto Tech Fest Children's Declaration on AI: the most-voted lines, on one page. */
    public function declarationPdf(): \Illuminate\Http\Response
    {
        return self::declarationDocument(Event::current())->stream('tototechfest-childrens-declaration-on-ai.pdf');
    }

    public static function declarationDocument(Event $event): \Barryvdh\DomPDF\PDF
    {
        return Pdf::view('pdf.declaration', [
            'lines' => RoomVote::declaration($event),
            'event' => $event->publicFacts(),
            'voters' => DeclarationVote::query()->distinct()->count('voter'),
        ]);
    }

    /** The latest lightning round and every team's answer, to tick. */
    private static function lightning(Event $event): ?array
    {
        $round = LightningRound::query()->where('event_id', $event->id)->latest('id')->first();
        if (! $round) {
            return null;
        }
        $entries = BonusEntry::query()->where('lightning_round_id', $round->id)->get()->keyBy('team_id');

        return [
            'id' => $round->id,
            'prompt' => $round->promptText(),
            'open' => $round->isOpen(),
            'remaining' => max(0, (int) now()->diffInSeconds($round->ends_at, false)),
            'answers' => $event->teams()->orderBy('number')->get()->map(fn ($t) => [
                'team' => $t->label(),
                'entry' => ($e = $entries->get($t->id)) ? ['id' => $e->id, 'text' => $e->text, 'ticked' => (bool) $e->ticked_at, 'flags' => $e->flags ?: []] : null,
            ]),
        ];
    }

    /** Fires a lightning bonus on every team screen: a fixed prompt, for a short time. */
    public function fireLightning(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'prompt' => ['required', Rule::in(array_keys(config('workspace.lightning_prompts')))],
            'seconds' => ['nullable', 'integer', 'min:30', 'max:300'],
        ]);
        $event = Event::current();
        LightningRound::query()->where('event_id', $event->id)->where('ends_at', '>', now())->update(['ends_at' => now()]);
        LightningRound::create([
            'event_id' => $event->id,
            'prompt' => $data['prompt'],
            'starts_at' => now(),
            'ends_at' => now()->addSeconds($data['seconds'] ?? (int) config('workspace.lightning_seconds', 60)),
        ]);

        return back()->with('success', 'Lightning bonus sent to every team screen.');
    }

    /** What is still open in the current phase, asked before Next (ROADMAP-V5 A4). */
    public function openWork(): \Illuminate\Http\JsonResponse
    {
        return response()->json(RunOfShow::openWork(Event::current()));
    }

    public function control(string $action): RedirectResponse
    {
        validator(['action' => $action], ['action' => ['required', Rule::in(LiveState::ACTIONS)]])->validate();
        $event = Event::current();
        $ok = LiveState::for($event)->apply($action, count($event->phases()));

        return $ok ? back() : back()->with('error', 'That control does nothing right now.');
    }
}
