<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Registration;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Draws checked-in teens into teams of up to 8 (from one teen, DECISIONS 107) and gives each team up to four cleared adults, and spreads the
 * mentor logins across the teams (DECISIONS 99).
 * Every team takes the same challenge (event setting `challenge`). Re-running the draw replaces the previous one.
 */
class TeamDraw
{
    /** @return array{teams:int, teens:int, adults:int, short_adults:int, mentors:int} */
    public function run(Event $event, bool $includeConfirmed = false, ?int $seed = null, ?int $maxPerTeam = null): array
    {
        $min = (int) $event->setting('team_size.min', 1);
        $max = $maxPerTeam ?? (int) $event->setting('team_size.max', 8); // the organiser may set it for one draw
        $min = min($min, $max);
        $perTeam = (int) $event->setting('adults_per_team', 4);

        $statuses = $includeConfirmed ? ['checked_in', 'confirmed'] : ['checked_in'];
        // Festival children under 13 (the 5-8 and 9-12 tracks, DECISIONS 103) have their own sessions, not hackathon teams.
        // Adult participants who consented for themselves (the 18+ track, DECISIONS 109) are in the draw.
        $teens = $event->registrations()->where('role', 'teen')->whereIn('status', $statuses)
            ->where(fn ($q) => $q->whereNull('age_track')->orWhereIn('age_track', ['13-17', Registration::ADULT_TRACK]))->get();
        $adults = $event->registrations()->whereIn('role', Registration::TEAM_ADULT_ROLES)
            ->where('cleared', true)->whereIn('status', ['confirmed', 'checked_in'])->get();

        $count = self::teamCount($teens->count(), $min, $max);

        return DB::transaction(function () use ($event, $teens, $adults, $count, $perTeam, $seed) {
            $event->registrations()->update(['team_id' => null]);
            User::query()->whereIn('team_id', $event->teams()->pluck('id'))->update(['team_id' => null]);
            $event->teams()->delete();

            if ($count === 0) {
                return ['teams' => 0, 'teens' => 0, 'adults' => 0, 'short_adults' => 0, 'mentors' => 0];
            }

            $teams = collect(range(1, $count))->map(fn ($n) => Team::create([
                'event_id' => $event->id,
                'number' => $n,
                'stream' => $event->setting('challenge', 'shape'),
            ]));

            // Spread ages evenly: shuffle, then sort by age and deal round-robin.
            $dealt = $this->shuffle($teens, $seed)->sortBy('age')->values();
            foreach ($dealt as $i => $teen) {
                $teen->update(['team_id' => $teams[$i % $count]->id]);
            }

            // Mix adult roles: alternate mentors and children officers/lawyers.
            $byRole = $this->shuffle($adults, $seed)->groupBy('role');
            $mixed = collect();
            while ($byRole->flatten()->isNotEmpty()) {
                foreach (Registration::TEAM_ADULT_ROLES as $role) {
                    if (($byRole[$role] ?? collect())->isNotEmpty()) {
                        $mixed->push($byRole[$role]->shift());
                    }
                }
            }
            $assigned = 0;
            foreach ($mixed->values() as $i => $adult) {
                if ($i >= $count * $perTeam) {
                    break;
                }
                $adult->update(['team_id' => $teams[$i % $count]->id]);
                $assigned++;
            }

            // Mentor logins lead the groups (DECISIONS 99): every active one, spread evenly, several per team.
            $mentors = $this->shuffle(User::query()->where('role', 'mentor')->whereNull('disabled_at')->get(), $seed)->values();
            foreach ($mentors as $i => $mentor) {
                $mentor->forceFill(['team_id' => $teams[$i % $count]->id])->save();
            }

            return [
                'teams' => $count,
                'teens' => $teens->count(),
                'adults' => $assigned,
                'short_adults' => max(0, $count * $perTeam - $assigned),
                'mentors' => $mentors->count(),
            ];
        });
    }

    /** The fewest teams that keep every team at or under the maximum; at least the minimum where possible. */
    public static function teamCount(int $teens, int $min, int $max): int
    {
        if ($teens === 0) {
            return 0;
        }
        $count = (int) ceil($teens / $max);
        // If teams would fall under the minimum, use fewer (larger, capped) teams where that fits.
        while ($count > 1 && intdiv($teens, $count) < $min && (int) ceil($teens / ($count - 1)) <= $max) {
            $count--;
        }

        return $count;
    }

    private function shuffle(Collection $items, ?int $seed): Collection
    {
        if ($seed === null) {
            return $items->shuffle();
        }

        return $items->shuffle($seed);
    }
}
