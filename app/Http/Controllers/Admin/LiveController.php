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
use App\Services\WallStage;
use App\Support\Audit;
use App\Support\OrgProfile;
use App\Support\Pdf;
use Illuminate\Http\JsonResponse;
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
            'prompts' => collect($event->lightningPrompts())->map(fn ($text, $key) => compact('key', 'text'))->values(),
            'lightning' => self::lightning($event),
            'votes' => self::votesData($event),
        ]);
    }

    public static function votesData(Event $event): array
    {
        return [
            ...RoomVote::states($event),
            'peoplesChoiceOn' => $event->peoplesChoiceOn(),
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
        if ($data['vote'] === 'peoples_choice' && ! Event::current()->peoplesChoiceOn()) {
            return back()->with('error', "People's Choice is switched off for this event, on Judging and teams.");
        }
        $live = LiveState::for(Event::current());
        $live->update([$data['vote'] === 'declaration' ? 'declaration_vote' : 'peoples_choice' => $data['state']]);
        $what = $data['vote'] === 'declaration' ? 'Declaration vote' : "People's Choice";

        return back()->with('success', "$what is now {$data['state']}.");
    }

    /**
     * What the live wall shows (ROADMAP-V5 A6, DECISIONS 114): a scene, the team in the spotlight or pitching,
     * and the pitch timer. The wall picks it up within two seconds. Audited.
     */
    public function wall(Request $request): RedirectResponse
    {
        $event = Event::current();
        $data = $request->validate([
            'scene' => ['sometimes', Rule::in(array_keys(WallStage::SCENES))],
            'team_id' => ['sometimes', 'nullable', 'integer', Rule::exists('teams', 'id')->where('event_id', $event->id)],
            'pitch' => ['sometimes', 'nullable', Rule::in(['start', 'reset'])],
        ]);
        WallStage::set($event, $data);
        $stage = WallStage::state($event);
        Audit::record('wall.scene', null, ['scene' => $stage['scene'], 'team' => $stage['team']['number'] ?? null, 'pitch' => $data['pitch'] ?? null]);
        $what = WallStage::SCENES[$stage['scene']].($stage['team'] && in_array($stage['scene'], WallStage::TEAM_SCENES, true) ? ": {$stage['team']['label']}" : '');

        return back()->with('success', match ($data['pitch'] ?? null) {
            'start' => "Pitch timer started for {$stage['team']['label']}.",
            'reset' => 'Pitch timer reset.',
            default => "The wall shows $what.",
        });
    }

    /** The children's declaration: the most-voted lines, on one page. */
    public function declarationPdf(): \Illuminate\Http\Response
    {
        return self::declarationDocument(Event::current())->stream(Event::current()->fileName('childrens-declaration-on-ai.pdf'));
    }

    public static function declarationDocument(Event $event): \Barryvdh\DomPDF\PDF
    {
        return Pdf::view('pdf.declaration', [
            'lines' => RoomVote::declaration($event),
            'event' => $event->publicFacts(),
            'heading' => OrgProfile::festival($event->organisation) ? "The Toto Tech Fest Children's Declaration on AI" : "{$event->name}: the children's declaration",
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
            'prompt' => ['required', Rule::in(array_keys(Event::current()->lightningPrompts()))],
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
    public function openWork(): JsonResponse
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
