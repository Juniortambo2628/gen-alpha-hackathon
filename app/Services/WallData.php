<?php

namespace App\Services;

use App\Models\DeclarationLine;
use App\Models\DeclarationVote;
use App\Models\Event;
use App\Models\PeoplesChoiceVote;
use App\Models\Rating;

/** What the live wall shows: counts and approved lines, never names. */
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

    public static function payload(Event $event): array
    {
        $teamIds = $event->teams()->pluck('id');
        $lines = DeclarationLine::query()->with('team')->where('approved', true)->whereIn('team_id', $teamIds)
            ->latest('approved_at')->limit(12)->get();
        $teamsWithInput = Rating::query()->whereIn('team_id', $teamIds)->distinct()->count('team_id');

        return [
            'clauses' => self::clauses($event),
            'lines' => $lines->map(fn ($l) => ['id' => $l->id, 'text' => $l->text, 'team' => $l->team->label()])->values(),
            'teamsCaptured' => $teamsWithInput,
            'fun' => Bonus::leaderboard($event),
            'votes' => self::votes($event),
            'teamsTotal' => $teamIds->count(),
            'updatedAt' => now()->format('H:i:s'),
        ];
    }
}
