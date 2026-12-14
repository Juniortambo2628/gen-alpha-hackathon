<?php

namespace App\Services;

use App\Models\DeclarationLine;
use App\Models\DeclarationVote;
use App\Models\Event;
use App\Models\LiveState;
use App\Models\PeoplesChoiceVote;
use App\Models\Registration;
use App\Models\Remix;
use App\Models\Team;
use App\Support\WordFilter;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Room-wide votes, cast from each checked-in teen's own pass: dot votes on the declaration lines and a
 * People's Choice vote. Plus Remix, where a team builds on another team's approved line.
 * Every count is by team code; nothing here ever shows who voted.
 */
class RoomVote
{
    public const STATES = ['off', 'open', 'closed'];

    public static function voter(Registration $r): string
    {
        return 'r:'.$r->id;
    }

    /** Only teens who were checked in vote. */
    public static function canVote(Registration $r): bool
    {
        return $r->isTeen() && $r->status === 'checked_in';
    }

    public static function states(Event $event): array
    {
        $live = LiveState::for($event);

        return [
            'declaration' => $live->declaration_vote ?? 'off',
            // Switched off on Judging and teams (DECISIONS 129), People's Choice stays off on every screen.
            'peoplesChoice' => $event->peoplesChoiceOn() ? ($live->peoples_choice ?? 'off') : 'off',
        ];
    }

    /* ------------------------- Declaration lines ------------------------- */

    /** Approved lines with their dot votes, most votes first. */
    public static function lines(Event $event): Collection
    {
        return DeclarationLine::query()->with('team')->withCount('votes')->where('approved', true)
            ->whereIn('team_id', $event->teams()->pluck('id'))
            ->orderByDesc('votes_count')->orderBy('approved_at')->orderBy('id')->get();
    }

    public static function ranking(Event $event): array
    {
        return self::lines($event)->map(fn (DeclarationLine $l) => [
            'id' => $l->id, 'text' => $l->text, 'team' => $l->team->label(), 'votes' => $l->votes_count,
        ])->values()->all();
    }

    /** The lines that make the declaration: the most-voted, up to `declaration_top`. */
    public static function declaration(Event $event): array
    {
        $top = (int) $event->setting('declaration_top', 10);
        $lines = self::lines($event);
        if ($lines->sum('votes_count') > 0) {
            $lines = $lines->where('votes_count', '>', 0);
        }

        return $lines->take($top)->map(fn ($l) => ['text' => $l->text, 'team' => $l->team->label(), 'votes' => $l->votes_count])->values()->all();
    }

    public static function myLineVotes(Registration $r): array
    {
        return DeclarationVote::query()->where('voter', self::voter($r))->pluck('declaration_line_id')->all();
    }

    /** Adds or takes back a dot. Each pass has `votes_per_member` dots, one per line. */
    public static function toggleLine(Event $event, Registration $r, DeclarationLine $line): void
    {
        if (self::states($event)['declaration'] !== 'open') {
            throw ValidationException::withMessages(['vote' => 'The declaration vote is not open.']);
        }
        abort_unless($line->approved && $line->team?->event_id === $event->id, 404);
        $voter = self::voter($r);
        $existing = DeclarationVote::query()->where('declaration_line_id', $line->id)->where('voter', $voter)->first();
        if ($existing) {
            $existing->delete();

            return;
        }
        $max = (int) config('workspace.votes_per_member', 3);
        if (DeclarationVote::query()->where('voter', $voter)->count() >= $max) {
            throw ValidationException::withMessages(['vote' => "You have used all $max dots. Tap one of yours to take it back."]);
        }
        DeclarationVote::create(['declaration_line_id' => $line->id, 'voter' => $voter]);
    }

    /* ---------------------------- People's Choice ---------------------------- */

    public static function myTeamVote(Event $event, Registration $r): ?int
    {
        return PeoplesChoiceVote::query()->where('event_id', $event->id)->where('voter', self::voter($r))->value('team_id');
    }

    /** One vote per pass, for any team but your own. You can change it while voting is open. */
    public static function voteTeam(Event $event, Registration $r, Team $team): void
    {
        if (self::states($event)['peoplesChoice'] !== 'open') {
            throw ValidationException::withMessages(['team' => "People's Choice voting is not open."]);
        }
        abort_unless($team->event_id === $event->id, 404);
        if ($team->id === $r->team_id) {
            throw ValidationException::withMessages(['team' => 'Vote for a team other than your own.']);
        }
        PeoplesChoiceVote::updateOrCreate(['event_id' => $event->id, 'voter' => self::voter($r)], ['team_id' => $team->id]);
    }

    /** @return list<array{team:string, votes:int}> most votes first */
    public static function peoplesTally(Event $event): array
    {
        $counts = PeoplesChoiceVote::query()->where('event_id', $event->id)->selectRaw('team_id, count(*) as n')->groupBy('team_id')->pluck('n', 'team_id');

        return $event->teams()->orderBy('number')->get()
            ->map(fn (Team $t) => ['team' => $t->label(), 'votes' => (int) ($counts[$t->id] ?? 0)])
            ->sortByDesc('votes')->values()->all();
    }

    /** The People's Choice winners (joint if tied), once voting has closed. */
    public static function peoplesWinners(Event $event): array
    {
        $tally = collect(self::peoplesTally($event));
        $top = $tally->max('votes');

        return $top ? $tally->where('votes', $top)->pluck('team')->values()->all() : [];
    }

    /* ---------------------------- Deck → declaration ---------------------------- */

    /** A team's "line for the declaration" deck answer becomes a line waiting for approval. */
    public static function syncDeckLine(Team $team, ?string $text): void
    {
        $line = DeclarationLine::query()->where('team_id', $team->id)->where('source', 'deck')->first();
        if ($text === null || trim($text) === '') {
            if ($line && ! $line->approved) {
                $line->delete();
            }

            return;
        }
        if ($line && $line->text === $text) {
            return;
        }
        // A changed line needs approving again, and its votes no longer apply.
        $line?->votes()->delete();
        DeclarationLine::updateOrCreate(
            ['team_id' => $team->id, 'source' => 'deck'],
            ['text' => $text, 'approved' => false, 'approved_at' => null],
        );
    }

    /* ---------------------------- Remix ---------------------------- */

    /** Remix opens once the pitches start (the `remix_from` phase) and stays open. */
    public static function remixOpen(Event $event): bool
    {
        $state = RunOfShow::state($event);
        if ($state['status'] === 'finished') {
            return true;
        }
        $from = collect($event->phases())->search(fn ($p) => $p['key'] === $event->setting('remix_from', 'pitches'));

        return $from !== false && $state['phaseIndex'] !== null && $state['phaseIndex'] >= $from;
    }

    /** Other teams' approved lines a team can build on. */
    public static function remixSources(Team $team): array
    {
        return DeclarationLine::query()->with('team')->where('approved', true)->where('team_id', '!=', $team->id)
            ->whereIn('team_id', Team::query()->where('event_id', $team->event_id)->pluck('id'))
            ->orderBy('team_id')->get()
            ->map(fn ($l) => ['lineId' => $l->id, 'teamId' => $l->team_id, 'team' => $l->team->label(), 'text' => $l->text])->values()->all();
    }

    public static function remixes(Team $team): array
    {
        return $team->remixes()->with('source')->get()->map(fn (Remix $r) => [
            'id' => $r->id, 'source' => $r->source->label(), 'sourceTeamId' => $r->source_team_id, 'keep' => $r->keep, 'add' => $r->add, 'flags' => $r->flags ?: [],
        ])->all();
    }

    /** Every remix in the event, credited to both team codes. */
    public static function allRemixes(Event $event): array
    {
        return Remix::query()->with(['team', 'source'])->whereIn('team_id', $event->teams()->pluck('id'))->orderBy('id')->get()
            ->map(fn (Remix $r) => ['by' => $r->team->label(), 'buildsOn' => $r->source->label(), 'keep' => $r->keep, 'add' => $r->add, 'flags' => $r->flags ?: []])->all();
    }

    public static function saveRemix(Team $team, int $lineId, string $keep, string $add, ?int $registrationId): void
    {
        $source = collect(self::remixSources($team))->firstWhere('lineId', $lineId);
        if (! $source) {
            throw ValidationException::withMessages(['line' => 'Pick another team\'s approved line.']);
        }
        $keep = trim(preg_replace('/\s+/', ' ', $keep));
        $add = trim(preg_replace('/\s+/', ' ', $add));
        Remix::updateOrCreate(['team_id' => $team->id, 'source_team_id' => $source['teamId']], [
            'declaration_line_id' => $lineId,
            'keep' => $keep,
            'add' => $add,
            'flags' => array_values(array_unique([...WordFilter::flags($keep), ...WordFilter::flags($add)])) ?: null,
            'registration_id' => $registrationId,
        ]);
    }
}
