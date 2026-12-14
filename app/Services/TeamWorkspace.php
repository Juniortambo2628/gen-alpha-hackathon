<?php

namespace App\Services;

use App\Models\CardVote;
use App\Models\Event;
use App\Models\IdeaCard;
use App\Models\Rating;
use App\Models\Registration;
use App\Models\Team;
use App\Models\TeamDevice;
use App\Models\TeamNudge;
use Illuminate\Support\Facades\Cache;

/**
 * What a team's screens, its mentor and the organisers see of the workspace. Codes only, never names.
 * Author codes are shown only to the team itself (to show everyone contributed).
 */
class TeamWorkspace
{
    public const VIEW_TEAM = 'team';

    public const VIEW_MENTOR = 'mentor';

    public const VIEW_ORGANISER = 'organiser';

    /** @param  Registration|null  $as  the teammate the group rep is answering for (DECISIONS 98), if any */
    public static function state(Team $team, string $view, ?TeamDevice $device = null, ?Registration $as = null): array
    {
        $actorId = $as?->id ?? $device?->registration_id;
        $event = Event::current();
        $cards = $team->cards()->with('author:id,code')->withCount('votes')->get();
        $voter = $device?->voterKey($as);
        $mine = $voter ? CardVote::query()->where('team_id', $team->id)->where('voter', $voter)->pluck('idea_card_id')->all() : [];
        $votesPer = (int) config('workspace.votes_per_member', 3);

        $teens = $team->teens()->orderBy('code')->get(['id', 'code']);
        $deck = Deck::answers($team);
        $contributors = $cards->pluck('registration_id')
            ->merge($team->ratings()->pluck('registration_id'))
            ->merge($team->deckAnswers()->pluck('registration_id'))
            ->filter()->unique();

        $state = [
            'team' => ['id' => $team->id, 'number' => $team->number, 'stream' => $team->stream, 'label' => $team->label(), 'persona' => Deck::persona($team)],
            'cards' => $cards->sortByDesc('votes_count')->values()->map(fn (IdeaCard $c) => array_filter([
                'id' => $c->id,
                'text' => $c->text,
                'step' => $c->step,
                'votes' => $c->votes_count,
                'mine' => in_array($c->id, $mine, true),
                'author' => $view === self::VIEW_TEAM ? ($c->author?->code ?? 'Main screen') : null,
                'own' => $device ? ($actorId ? $c->registration_id === $actorId : $c->registration_id === null) : null,
                'flags' => $view === self::VIEW_ORGANISER ? ($c->flags ?: []) : null,
            ], fn ($v) => $v !== null))->all(),
            'votesLeft' => $device ? max(0, $votesPer - count($mine)) : null,
            'votesPer' => $votesPer,
            'members' => $teens->map(fn ($t) => [
                'code' => $t->code,
                'contributed' => $contributors->contains($t->id),
                'rep' => $t->id === $team->rep_registration_id,
            ])->values()->all(),
            'ratings' => $team->rates() ? self::ratings($team, $event) : [],
            'locks' => self::locks($team, $device),
            'nudge' => self::currentNudge($team),
            'me' => $device ? $device->displayCode() : null,
            'answeringFor' => $as?->code,
            'rep' => $team->rep_registration_id ? $teens->firstWhere('id', $team->rep_registration_id)?->code : null,
            'canAnswerForOthers' => $device ? $team->canAnswerForOthers($device) : false,
            'deck' => (object) $deck,
            'bonus' => Bonus::teamState($team, $event),
            'bonusEntries' => $view === self::VIEW_TEAM ? null : Bonus::entries($team),
            'feedback' => $device ? [
                'open' => Feedback::isOpen($event),
                'byPass' => $actorId !== null,
                'sent' => Feedback::sent($event, Feedback::key($as ?? $device->registration, $device)),
            ] : null,
            // Room votes are on each teen's pass; the screen points there while voting is open (DECISIONS 98).
            'roomVote' => $device ? self::roomVote($event, $team, $device, $as) : null,
            'mentor' => (bool) $device?->isMentor(),
            'remix' => [
                'open' => RoomVote::remixOpen($event),
                'sources' => RoomVote::remixSources($team),
                'mine' => RoomVote::remixes($team),
            ],
            'progress' => self::progress($team, $event, $cards->count(), $contributors->count(), $teens->count(), $deck),
        ];

        return $state;
    }

    /**
     * Room votes are on each teen's pass; a team screen points there while voting is open (DECISIONS 98).
     * A mentor's screen carries the ballot itself, for the teen it is handed to (DECISIONS 99): codes only.
     */
    private static function roomVote(Event $event, Team $team, TeamDevice $device, ?Registration $as): array
    {
        $states = RoomVote::states($event);
        $open = in_array('open', [$states['declaration'], $states['peoplesChoice']], true);
        $r = $device->registration;
        $out = ['open' => $open, 'url' => $open && $r?->qr_token && RoomVote::canVote($r) ? route('pass.vote', $r->qr_token) : null];
        if (! $device->isMentor() || ! $open) {
            return $out;
        }
        $voter = $as && RoomVote::canVote($as) ? $as : null;
        $mine = $voter ? RoomVote::myLineVotes($voter) : [];

        return [...$out, 'ballot' => [
            // Only what is open: the closed results are on the wall and each pass, not on a team screen.
            'states' => array_map(fn ($s) => $s === 'open' ? 'open' : 'off', $states),
            'dots' => (int) config('workspace.votes_per_member', 3),
            'canVote' => $voter !== null,
            // Fixed order while the vote is open, so the ranking does not sway votes; no counts shown.
            'lines' => $states['declaration'] === 'open' ? collect(RoomVote::ranking($event))->sortBy('id')
                ->map(fn ($l) => ['id' => $l['id'], 'text' => $l['text'], 'team' => $l['team'], 'mine' => in_array($l['id'], $mine, true)])->values()->all() : [],
            'teams' => $states['peoplesChoice'] === 'open' ? $event->teams()->orderBy('number')->get()
                ->map(fn (Team $t) => ['id' => $t->id, 'label' => $t->label(), 'own' => $t->id === $team->id])->values()->all() : [],
            'myTeamVote' => $voter ? RoomVote::myTeamVote($event, $voter) : null,
        ]];
    }

    public static function ratings(Team $team, Event $event): array
    {
        $saved = $team->ratings()->get()->keyBy('clause');

        return collect($event->setting('clauses'))->map(function ($label, $key) use ($saved) {
            /** @var Rating|null $r */
            $r = $saved[$key] ?? null;

            return [
                'clause' => $key,
                'label' => $label,
                'colour' => $r?->colour,
                'reason' => $r?->reason,
                'version' => $r?->version ?? 0,
                'confirmed' => (bool) $r?->confirmed_at,
                'id' => $r?->id,
            ];
        })->values()->all();
    }

    public static function progress(Team $team, Event $event, int $cards, int $contributors, int $teens, ?array $deck = null): array
    {
        $steps = Deck::template($team->stream)['steps'];
        $deck ??= Deck::answers($team);
        $deckDone = count(array_filter($steps, fn ($s) => Deck::stepDone($s, $deck)));
        $clauses = $team->rates() ? count($event->setting('clauses', [])) : 0;
        $rated = $clauses ? $team->ratings()->count() : 0;
        // A simple 0-100 score for the organiser's overview: cards, everyone's voice and ratings.
        $parts = [min(1, $cards / 6), $teens ? $contributors / $teens : 0];
        if ($clauses) {
            $parts[] = $rated / $clauses;
        }
        $parts[] = $deckDone / max(1, count($steps));
        $parts[] = $deckDone / max(1, count($steps)); // the deck counts double: it is what gets judged

        return [
            'cards' => $cards,
            'contributors' => $contributors,
            'teens' => $teens,
            'rated' => $rated,
            'clauses' => $clauses,
            'deckDone' => $deckDone,
            'deckSteps' => count($steps),
            'percent' => (int) round(array_sum($parts) / count($parts) * 100),
        ];
    }

    /* ---- Editing locks: "T-0042 is typing" (cache only, they expire by themselves) ---- */

    private static function lockKey(Team $team): string
    {
        return "workspace:{$team->id}:locks";
    }

    public static function lock(Team $team, TeamDevice $device, string $field): void
    {
        $ttl = (int) config('workspace.lock_seconds', 10);
        $locks = self::liveLocks($team);
        $locks[$field] = ['by' => $device->displayCode(), 'device' => $device->id, 'until' => now()->addSeconds($ttl)->getTimestamp()];
        Cache::put(self::lockKey($team), $locks, $ttl * 3);
    }

    public static function unlock(Team $team, TeamDevice $device, string $field): void
    {
        $locks = self::liveLocks($team);
        if (($locks[$field]['device'] ?? null) === $device->id) {
            unset($locks[$field]);
            Cache::put(self::lockKey($team), $locks, 60);
        }
    }

    private static function liveLocks(Team $team): array
    {
        $now = now()->getTimestamp();

        return array_filter(Cache::get(self::lockKey($team), []), fn ($l) => $l['until'] >= $now);
    }

    /** Other devices' locks: field => code of who is typing. */
    public static function locks(Team $team, ?TeamDevice $device): array
    {
        $out = [];
        foreach (self::liveLocks($team) as $field => $l) {
            if ($l['device'] !== $device?->id) {
                $out[$field] = $l['by'];
            }
        }

        return $out;
    }

    public static function currentNudge(Team $team): ?array
    {
        $n = TeamNudge::query()->where('team_id', $team->id)
            ->where('created_at', '>=', now()->subSeconds((int) config('workspace.nudge_seconds', 120)))
            ->latest('id')->first();
        $text = $n ? (config('workspace.nudges')[$n->nudge] ?? null) : null;

        return $text ? ['id' => $n->id, 'key' => $n->nudge, 'text' => $text] : null;
    }
}
