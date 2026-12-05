<?php

namespace App\Http\Controllers;

use App\Models\CardVote;
use App\Models\Event;
use App\Models\IdeaCard;
use App\Models\Rating;
use App\Models\TeamDevice;
use App\Services\Deck;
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
        ]);
    }

    public function state(Request $request): JsonResponse
    {
        $device = $this->device($request);

        return response()->json(TeamWorkspace::state($device->team, TeamWorkspace::VIEW_TEAM, $device))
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
            'registration_id' => $device->registration_id,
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
        // Your own cards; the main screen can tidy any card on the board.
        abort_unless($device->registration_id === null || $card->registration_id === $device->registration_id, 403);
        $card->delete();

        return $this->state($request);
    }

    public function vote(Request $request, IdeaCard $card): JsonResponse
    {
        $device = $this->device($request);
        abort_unless($card->team_id === $device->team_id, 404);
        $voter = $device->voterKey();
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
        abort_unless($device->team->stream === 'protect', 404);
        if (! RunOfShow::isUnlocked($event, 'rate')) {
            return response()->json(['message' => 'Rating opens when the organiser starts that part of the session.'], 423);
        }
        $data = $request->validate([
            'clause' => ['required', Rule::in(array_keys($event->setting('clauses')))],
            'colour' => ['required', Rule::in(array_keys(Rating::COLOURS))],
            'reason' => ['nullable', 'string', 'max:280'],
            'version' => ['required', 'integer', 'min:0'],
        ]);

        return DB::transaction(function () use ($request, $device, $data) {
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
                'registration_id' => $device->registration_id,
                'version' => $current + 1,
                'confirmed_at' => null, // a change needs the adult's review again
                'confirmed_by' => null,
            ];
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

        return DB::transaction(function () use ($request, $device, $data) {
            $conflict = Deck::save($device->team, $data['step'], $data['field'], $data['value'] ?? null, (int) $data['version'], $device->registration_id, null);
            if ($conflict) {
                return response()->json(['message' => 'Someone on your team changed this.', 'conflict' => $conflict], 409);
            }
            TeamWorkspace::unlock($device->team, $device, "deck.{$data['step']}.{$data['field']}");

            return $this->state($request);
        });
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
