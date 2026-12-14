<?php

namespace App\Http\Controllers;

use App\Models\BonusEntry;
use App\Models\CardVote;
use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\IdeaCard;
use App\Models\Rating;
use App\Models\Registration;
use App\Models\Team;
use App\Models\TeamDevice;
use App\Services\Bonus;
use App\Services\Deck;
use App\Services\Feedback;
use App\Services\RoomVote;
use App\Services\RunOfShow;
use App\Services\TeamWorkspace;
use App\Support\WordFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The team workspace (/team): idea cards, dot votes and clause ratings. JSON endpoints, polled every 5 s. */
class TeamWorkspaceController extends Controller
{
    private function device(Request $request): TeamDevice
    {
        return $request->attributes->get('team_device');
    }

    /**
     * Who an answer is credited to: the teen on this device, or, when the group rep's phone or the team's main screen
     * sends `as` (a teammate's code), that teammate (DECISIONS 98). A mentor's screen answers the same way (DECISIONS 99).
     * Anyone else asking is refused.
     */
    private function actor(Request $request): ?Registration
    {
        $device = $this->device($request);
        $code = $request->input('as', $request->query('as'));
        if (! is_string($code) || $code === '') {
            return $device->registration;
        }
        $team = $device->team;
        abort_unless($team->canAnswerForOthers($device), 403, 'Only a mentor or the group rep can answer for a teammate.');
        $teen = $team->teens()->where('code', strtoupper(trim($code)))->first();
        abort_unless($teen, 422, 'That code is not on your team.');

        return $teen;
    }

    /** Dots, room votes and feedback are each teen's own choice: on a mentor's screen the teen's code is required. */
    private function teenActor(Request $request): ?Registration
    {
        $actor = $this->actor($request);
        if (! $actor && $this->device($request)->isMentor()) {
            abort(response()->json(['message' => 'Pick whose turn it is first, then hand them the screen.'], 422));
        }

        return $actor;
    }

    public function show(Request $request): Response
    {
        $device = $this->device($request);
        $event = Event::current();

        return Inertia::render('Team/Workspace', [
            'initial' => TeamWorkspace::state($device->team, TeamWorkspace::VIEW_TEAM, $device),
            'live' => RunOfShow::state($event),
            'cardMax' => (int) config('workspace.card_max', 140),
            'template' => Deck::template($device->team->stream),
            'icons' => Deck::icons(),
            'feedbackForm' => Feedback::form(),
        ]);
    }

    public function state(Request $request): JsonResponse
    {
        $device = $this->device($request);

        return response()->json(TeamWorkspace::state($device->team, TeamWorkspace::VIEW_TEAM, $device, $this->actor($request)))
            ->header('Cache-Control', 'no-store');
    }

    public function addCard(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $data = $request->validate([
            'text' => ['required', 'string', 'min:2', 'max:'.(int) config('workspace.card_max', 140)],
            'step' => ['nullable', 'string', 'max:32'],
        ], ['text.max' => 'Cards are 140 characters at most.']);
        if ($device->team->cards()->count() >= (int) config('workspace.cards_per_team', 200)) {
            return response()->json(['message' => 'Your board is full. Remove a card first.'], 422);
        }
        $text = trim(preg_replace('/\s+/', ' ', $data['text']));
        IdeaCard::create([
            'team_id' => $device->team_id,
            'registration_id' => $this->actor($request)?->id,
            'step' => $data['step'] ?? null,
            'text' => $text,
            'flags' => WordFilter::flags($text) ?: null,
        ]);

        return $this->state($request);
    }

    public function deleteCard(Request $request, IdeaCard $card): JsonResponse
    {
        $device = $this->device($request);
        abort_unless($card->team_id === $device->team_id, 404);
        // Your own cards (or the teammate's the rep answers for); the main screen can tidy any card on the board.
        $actor = $this->actor($request);
        abort_unless($device->registration_id === null || $card->registration_id === $actor?->id, 403);
        $card->delete();

        return $this->state($request);
    }

    public function vote(Request $request, IdeaCard $card): JsonResponse
    {
        $device = $this->device($request);
        abort_unless($card->team_id === $device->team_id, 404);
        $voter = $device->voterKey($this->teenActor($request));
        $limit = (int) config('workspace.votes_per_member', 3);

        $result = DB::transaction(function () use ($card, $voter, $limit, $device) {
            $existing = CardVote::query()->where('idea_card_id', $card->id)->where('voter', $voter)->first();
            if ($existing) {
                $existing->delete(); // tapping again takes the dot back

                return true;
            }
            if (CardVote::query()->where('team_id', $device->team_id)->where('voter', $voter)->lockForUpdate()->count() >= $limit) {
                return false;
            }
            CardVote::create(['idea_card_id' => $card->id, 'team_id' => $device->team_id, 'voter' => $voter]);

            return true;
        });
        if (! $result) {
            return response()->json(['message' => "You've used your {$limit} dots. Tap one of your dots to move it."], 422);
        }

        return $this->state($request);
    }

    /**
     * Saves one clause rating. `version` is the version the device last saw; if someone on the team saved
     * since, nothing is written and the device is shown both answers to pick from (409).
     */
    public function rate(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $event = Event::current();
        abort_unless($device->team->rates(), 404);
        if (! RunOfShow::isUnlocked($event, 'rate')) {
            return response()->json(['message' => 'Rating opens when the organiser starts that part of the session.'], 423);
        }
        $data = $request->validate([
            'clause' => ['required', Rule::in(array_keys($event->setting('clauses')))],
            'colour' => ['required', Rule::in(array_keys(Rating::COLOURS))],
            'reason' => ['nullable', 'string', 'max:280'],
            'version' => ['required', 'integer', 'min:0'],
        ]);

        $actor = $this->actor($request);

        return DB::transaction(function () use ($request, $device, $data, $actor) {
            $rating = Rating::query()->where('team_id', $device->team_id)->where('clause', $data['clause'])->lockForUpdate()->first();
            $current = $rating?->version ?? 0;
            if ($current !== (int) $data['version']) {
                return response()->json([
                    'message' => 'Someone on your team changed this.',
                    'conflict' => ['colour' => $rating?->colour, 'reason' => $rating?->reason, 'version' => $current],
                ], 409);
            }
            $values = [
                'colour' => $data['colour'],
                'reason' => isset($data['reason']) ? trim($data['reason']) : null,
                'registration_id' => $actor?->id,
                'version' => $current + 1,
                // A change needs the adult's review again, unless the adult is the one holding the screen (DECISIONS 99).
                'confirmed_at' => $device->isMentor() ? now() : null,
                'confirmed_by' => $device->user_id,
            ];
            if ($device->isMentor()) {
                $values['user_id'] = $device->user_id;
            }
            $rating ? $rating->update($values) : Rating::create(['team_id' => $device->team_id, 'clause' => $data['clause'], ...$values]);
            TeamWorkspace::unlock($device->team, $device, 'rating.'.$data['clause']);

            return $this->state($request);
        });
    }

    /** Saves one box of the pitch deck, with the same version check as ratings. */
    public function deck(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $data = $request->validate([
            'step' => ['required', 'string', 'max:32'],
            'field' => ['required', 'string', 'max:32'],
            'value' => ['nullable', 'string', 'max:'.Deck::MAX_CHARS],
            'version' => ['required', 'integer', 'min:0'],
        ]);
        if (! Deck::stepUnlocked(Event::current(), $data['step'])) {
            return response()->json(['message' => 'This step opens when the organiser starts its part of the session.'], 423);
        }

        $actor = $this->actor($request);

        return DB::transaction(function () use ($request, $device, $data, $actor) {
            $conflict = Deck::save($device->team, $data['step'], $data['field'], $data['value'] ?? null, (int) $data['version'], $actor?->id, null);
            if ($conflict) {
                return response()->json(['message' => 'Someone on your team changed this.', 'conflict' => $conflict], 409);
            }
            TeamWorkspace::unlock($device->team, $device, "deck.{$data['step']}.{$data['field']}");

            return $this->state($request);
        });
    }

    /** A team's answer to a step bonus (once the step is done, while bonuses are open) or a lightning round. */
    public function bonus(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $event = Event::current();
        $team = $device->team;
        $data = $request->validate([
            'step' => ['nullable', 'string', 'max:32', 'required_without:lightning_id'],
            'lightning_id' => ['nullable', 'integer'],
            'text' => ['required', 'string', 'min:1', 'max:'.(int) config('workspace.bonus_max', 200)],
        ]);
        $text = trim(preg_replace('/\s+/', ' ', $data['text']));
        $where = ['team_id' => $team->id];

        if (! empty($data['lightning_id'])) {
            $round = Bonus::currentLightning($event);
            if (! $round || $round->id !== (int) $data['lightning_id']) {
                return response()->json(['message' => "Time's up for that lightning bonus."], 423);
            }
            $where['lightning_round_id'] = $round->id;
        } else {
            $step = collect(Deck::template($team->stream)['steps'])->firstWhere('key', $data['step']);
            if (! $step || empty($step['bonus'])) {
                return response()->json(['message' => 'That step has no bonus.'], 422);
            }
            if (! Bonus::stepBonusesOpen($event)) {
                return response()->json(['message' => 'Bonus challenges open during the building phases.'], 423);
            }
            if (! Deck::stepDone($step, Deck::answers($team))) {
                return response()->json(['message' => 'Finish the step first, then try its bonus.'], 422);
            }
            $where['step'] = $step['key'];
        }

        $entry = BonusEntry::query()->firstOrNew($where);
        if ($entry->ticked_at) {
            return response()->json(['message' => 'Your adult already ticked this one.'], 422);
        }
        $entry->fill(['text' => $text, 'flags' => WordFilter::flags($text) ?: null, 'registration_id' => $this->actor($request)?->id])->save();

        return $this->state($request);
    }

    /** Build on another team's approved line: what we keep, what we add. Credited to both team codes. */
    public function remix(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $event = Event::current();
        if (! RoomVote::remixOpen($event)) {
            return response()->json(['message' => 'Remix opens when the pitches start.'], 423);
        }
        $data = $request->validate([
            'line_id' => ['required', 'integer'],
            'keep' => ['required', 'string', 'min:3', 'max:200'],
            'add' => ['required', 'string', 'min:3', 'max:200'],
        ]);
        RoomVote::saveRemix($device->team, (int) $data['line_id'], $data['keep'], $data['add'], $this->actor($request)?->id);

        return $this->state($request);
    }

    /** Anonymous feedback from this screen: a teen's own phone counts as their pass, a main screen once. */
    public function feedback(Request $request): JsonResponse
    {
        $device = $this->device($request);
        Feedback::submit(Event::current(), Feedback::key($this->teenActor($request) ?? $device->registration, $device), $request->only(['answers', 'comment']));

        return $this->state($request);
    }

    /** A dot on a declaration line, from a mentor's screen for the teen it is handed to (DECISIONS 99). */
    public function roomLine(Request $request, DeclarationLine $line): JsonResponse
    {
        RoomVote::toggleLine(Event::current(), $this->roomVoter($request), $line);

        return $this->state($request);
    }

    /** A People's Choice vote, from a mentor's screen for the teen it is handed to (DECISIONS 99). */
    public function roomTeam(Request $request): JsonResponse
    {
        $event = Event::current();
        $data = $request->validate(['team_id' => ['required', 'integer']]);
        RoomVote::voteTeam($event, $this->roomVoter($request), Team::query()->where('event_id', $event->id)->findOrFail($data['team_id']));

        return $this->state($request);
    }

    /** Room votes on a team screen: only a mentor's, and only for a checked-in teen on the team. */
    private function roomVoter(Request $request): Registration
    {
        abort_unless($this->device($request)->isMentor(), 403, 'Room votes are cast from each teen\'s own pass.');
        $teen = $this->teenActor($request);
        abort_unless($teen && RoomVote::canVote($teen), 422, 'Only checked-in teens vote.');

        return $teen;
    }

    /** "T-0042 is typing": a 10-second lock, renewed while typing. Pass release=1 to let go. */
    public function lock(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $data = $request->validate(['field' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_.]+$/'], 'release' => ['boolean']]);
        if ($request->boolean('release')) {
            TeamWorkspace::unlock($device->team, $device, $data['field']);
        } else {
            TeamWorkspace::lock($device->team, $device, $data['field']);
        }

        return response()->json(['ok' => true]);
    }
}
