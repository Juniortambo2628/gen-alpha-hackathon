<?php

namespace App\Services;

use App\Models\DeclarationLine;
use App\Models\DeclarationVote;
use App\Models\Event;
use App\Models\PeoplesChoiceVote;
use App\Models\IdeaCard;
use App\Models\Rating;
use App\Models\Team;
use Illuminate\Support\Facades\Cache;

/** What the live wall shows: counts, approved lines and team names, never a child's name. */
class WallData
{
    public static function clauses(Event $event): array
    {
        $counts = Rating::query()
            ->whereIn('team_id', $event->teams()->pluck('id'))
            ->selectRaw('clause, colour, count(*) as n')
            ->groupBy('clause', 'colour')
            ->get();

        return collect($event->setting('clauses'))->map(fn ($label, $key) => [
            'key' => $key,
            'name' => $label,
            'green' => (int) ($counts->where('clause', $key)->firstWhere('colour', 'green')->n ?? 0),
            'amber' => (int) ($counts->where('clause', $key)->firstWhere('colour', 'amber')->n ?? 0),
            'red' => (int) ($counts->where('clause', $key)->firstWhere('colour', 'red')->n ?? 0),
        ])->values()->all();
    }

    /** Room votes for the hall screen: the declaration ranking, and People's Choice once it has closed. */
    public static function votes(Event $event): array
    {
        $states = RoomVote::states($event);

        return [
            ...$states,
            'lines' => $states['declaration'] === 'off' ? [] : array_slice(RoomVote::ranking($event), 0, 10),
            'voters' => $states['declaration'] === 'off' ? 0 : DeclarationVote::query()->distinct()->count('voter'),
            'peoplesVoters' => PeoplesChoiceVote::query()->where('event_id', $event->id)->count(),
            'winners' => $states['peoplesChoice'] === 'closed' ? RoomVote::peoplesWinners($event) : [],
        ];
    }

    /** Small words the cloud leaves out, so it shows what the teens asked for. */
    private const SMALL_WORDS = ['a', 'about', 'after', 'all', 'also', 'an', 'and', 'any', 'are', 'as', 'ask', 'asked', 'at', 'be', 'because',
        'before', 'being', 'but', 'by', 'can', 'could', 'do', 'does', 'for', 'from', 'get', 'has', 'have', 'how', 'if', 'in', 'into', 'is', 'it',
        'its', 'just', 'let', 'like', 'make', 'more', 'must', 'no', 'not', 'of', 'on', 'one', 'or', 'our', 'out', 'over', 'should', 'so', 'some',
        'than', 'that', 'the', 'their', 'them', 'then', 'there', 'they', 'this', 'to', 'too', 'up', 'us', 'very', 'was', 'we', 'what', 'when',
        'where', 'which', 'who', 'why', 'will', 'with', 'would', 'you', 'your'];

    /**
     * The wall's data. Most of it is the same for every wall, so it is worked out at most once every two seconds;
     * the scene and the team on show are read fresh each time (ROADMAP-V5 A6).
     */
    public static function payload(Event $event): array
    {
        $ttl = (int) config('genalpha.wall_cache_seconds', 2);
        $shared = $ttl > 0 ? Cache::remember("wall:{$event->id}:payload", $ttl, fn () => self::shared($event)) : self::shared($event);
        $stage = WallStage::state($event);
        $team = $stage['team'] && in_array($stage['scene'], WallStage::TEAM_SCENES, true) ? WallStage::team($event) : null;

        return [...$shared, 'stage' => $stage, 'spotlight' => $team ? Deck::full($team) : null];
    }

    private static function shared(Event $event): array
    {
        $teams = $event->teams()->orderBy('number')->get();
        $teamIds = $teams->pluck('id');
        $approved = DeclarationLine::query()->with('team')->where('approved', true)->whereIn('team_id', $teamIds)->latest('approved_at')->get();
        $teamsWithInput = Rating::query()->whereIn('team_id', $teamIds)->distinct()->count('team_id');

        return [
            'clauses' => self::clauses($event),
            'lines' => $approved->take(12)->map(fn ($l) => ['id' => $l->id, 'text' => $l->text, 'team' => $l->team->label()])->values()->all(),
            'words' => self::words($approved->pluck('text')->all()),
            'teamsCaptured' => $teamsWithInput,
            'fun' => Bonus::leaderboard($event),
            'votes' => self::votes($event),
            'progress' => self::progress($event, $teams),
            'finalists' => $teams->whereNotNull('shortlisted_at')->map(fn (Team $t) => $t->label())->values()->all(),
            'teamsTotal' => $teamIds->count(),
            'updatedAt' => now()->format('H:i:s'),
        ];
    }

    /** "8 of 10 teams have…": idea cards, every rule rated, every slide done; and slides team by team. */
    public static function progress(Event $event, $teams): array
    {
        $ids = $teams->pluck('id');
        $cards = IdeaCard::query()->whereIn('team_id', $ids)->selectRaw('team_id, count(*) as n')->groupBy('team_id')->pluck('n', 'team_id');
        $rated = Rating::query()->whereIn('team_id', $ids)->selectRaw('team_id, count(distinct clause) as n')->groupBy('team_id')->pluck('n', 'team_id');
        $clauses = count($event->setting('clauses', []));
        $perTeam = $teams->map(function (Team $t) {
            $steps = Deck::template($t->stream)['steps'];
            $answers = Deck::answers($t);

            return ['label' => $t->label(), 'deckDone' => count(array_filter($steps, fn ($s) => Deck::stepDone($s, $answers))), 'deckSteps' => count($steps)];
        })->values();

        return [
            'teams' => $teams->count(),
            'ideas' => $teams->filter(fn (Team $t) => ($cards[$t->id] ?? 0) > 0)->count(),
            'clauses' => $clauses,
            'rated' => $clauses ? $teams->filter(fn (Team $t) => $t->rates() && ($rated[$t->id] ?? 0) >= $clauses)->count() : 0,
            'decks' => $perTeam->filter(fn ($p) => $p['deckSteps'] && $p['deckDone'] >= $p['deckSteps'])->count(),
            'perTeam' => $perTeam->all(),
        ];
    }

    /**
     * The words teams use most in approved lines, for the word cloud: lower case, small words left out, at most 30.
     *
     * @param  list<string>  $texts
     * @return list<array{word: string, n: int}>
     */
    public static function words(array $texts): array
    {
        $counts = [];
        foreach ($texts as $text) {
            preg_match_all("/[\\p{L}][\\p{L}'’-]*/u", mb_strtolower($text), $m);
            foreach ($m[0] as $w) {
                $w = trim($w, "'’-");
                if (mb_strlen($w) < 3 || in_array($w, self::SMALL_WORDS, true)) {
                    continue;
                }
                $counts[$w] = ($counts[$w] ?? 0) + 1;
            }
        }
        arsort($counts);

        return collect(array_slice($counts, 0, 30, true))->map(fn ($n, $word) => ['word' => (string) $word, 'n' => $n])->values()->all();
    }
}
