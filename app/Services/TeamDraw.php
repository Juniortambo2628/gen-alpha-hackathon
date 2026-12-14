<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Registration;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Makes the teams (DECISIONS 99, 107; ROADMAP-V5 A5). Two ways:
 * - `random`: checked-in teens dealt into teams of up to the maximum, ages spread evenly. Options: keep each group
 *   (a family form or a school's consent) together, and spread schools across the teams.
 * - `groups`: each group becomes one team, which is what organisers did by hand on 13 Dec. A group bigger than the
 *   maximum is split evenly; teens with no group are made into teams of their own.
 * Either way each team gets up to four cleared adults, and the mentor logins are spread across the teams.
 * Every team takes the same challenge (event setting `challenge`).
 * A run replaces the teams that are not locked. Locked teams, and the people and mentors on them, stay as they are.
 */
class TeamDraw
{
    public const MODES = ['random', 'groups'];

    /**
     * @param  array{mode?: string, keep_groups?: bool, spread_schools?: bool}  $options
     * @return array{teams:int, teens:int, adults:int, short_adults:int, mentors:int, locked:int}
     */
    public function run(Event $event, bool $includeConfirmed = false, ?int $seed = null, ?int $maxPerTeam = null, array $options = []): array
    {
        $min = (int) $event->setting('team_size.min', 1);
        $max = max(1, $maxPerTeam ?? (int) $event->setting('team_size.max', 8)); // the organiser may set it for one draw
        $min = min($min, $max);
        $perTeam = (int) $event->setting('adults_per_team', 4);
        $mode = in_array($options['mode'] ?? 'random', self::MODES, true) ? ($options['mode'] ?? 'random') : 'random';

        $locked = $event->teams()->where('locked', true)->get();
        $keep = $locked->pluck('id');

        $statuses = $includeConfirmed ? ['checked_in', 'confirmed'] : ['checked_in'];
        // Festival children under 13 (the 5-8 and 9-12 tracks, DECISIONS 103) have their own sessions, not hackathon teams.
        // Adult participants who consented for themselves (the 18+ track, DECISIONS 109) are in the draw.
        $teens = $event->registrations()->where('role', 'teen')->whereIn('status', $statuses)
            ->where(fn ($q) => $q->whereNull('age_track')->orWhereIn('age_track', ['13-17', Registration::ADULT_TRACK]))
            ->where(fn ($q) => $q->whereNull('team_id')->orWhereNotIn('team_id', $keep))->get();
        $adults = $event->registrations()->whereIn('role', Registration::TEAM_ADULT_ROLES)
            ->where('cleared', true)->whereIn('status', ['confirmed', 'checked_in'])
            ->where(fn ($q) => $q->whereNull('team_id')->orWhereNotIn('team_id', $keep))->get();

        return DB::transaction(function () use ($event, $teens, $adults, $locked, $keep, $min, $max, $perTeam, $mode, $options, $seed) {
            $old = $event->teams()->whereNotIn('id', $keep)->pluck('id');
            $event->registrations()->whereIn('team_id', $old)->update(['team_id' => null]);
            User::query()->whereIn('team_id', $old)->update(['team_id' => null]);
            Team::query()->whereIn('id', $old)->delete();

            $buckets = $mode === 'groups'
                ? $this->groupsAsTeams($teens, $max, $seed)
                : $this->randomTeams($teens, $min, $max, (bool) ($options['keep_groups'] ?? false), (bool) ($options['spread_schools'] ?? false), $seed);
            $count = count($buckets);
            if ($count === 0) {
                return ['teams' => 0, 'teens' => 0, 'adults' => 0, 'short_adults' => 0, 'mentors' => 0, 'locked' => $locked->count()];
            }

            // New teams take the numbers the locked teams do not use, from 1.
            $taken = $locked->pluck('number')->all();
            $numbers = [];
            for ($n = 1; count($numbers) < $count; $n++) {
                if (! in_array($n, $taken, true)) {
                    $numbers[] = $n;
                }
            }
            $teams = collect($numbers)->map(fn ($n) => Team::create([
                'event_id' => $event->id,
                'number' => $n,
                'stream' => $event->trackFor($n),
            ]));
            foreach ($buckets as $i => $members) {
                Registration::query()->whereIn('id', collect($members)->pluck('id'))->update(['team_id' => $teams[$i]->id]);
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

            // Mentor logins lead the groups (DECISIONS 99): every active one not on a locked team, spread evenly.
            $mentors = $this->shuffle(User::query()->withRole('mentor')->whereNull('disabled_at')
                ->where(fn ($q) => $q->whereNull('team_id')->orWhereNotIn('team_id', $keep))->get(), $seed)->values();
            // With a number per team set (DECISIONS 129), the rest stay unplaced and pick a team on their screen.
            $cap = (int) $event->setting('mentors_per_team', 0);
            $placed = $cap > 0 ? min($mentors->count(), $count * $cap) : $mentors->count();
            foreach ($mentors as $i => $mentor) {
                $mentor->forceFill(['team_id' => $i < $placed ? $teams[$i % $count]->id : null])->save();
            }

            return [
                'teams' => $count,
                'teens' => $teens->count(),
                'adults' => $assigned,
                'short_adults' => max(0, $count * $perTeam - $assigned),
                'mentors' => $placed,
                'locked' => $locked->count(),
            ];
        });
    }

    /**
     * The random draw: the fewest teams that keep every team at or under the maximum, ages spread evenly.
     * Kept together, a group (split into even parts when bigger than the maximum) goes whole to the smallest team.
     * Spread, teens of one school go to different teams where they can.
     *
     * @return list<list<Registration>>
     */
    private function randomTeams(Collection $teens, int $min, int $max, bool $keepGroups, bool $spreadSchools, ?int $seed): array
    {
        $count = self::teamCount($teens->count(), $min, $max);
        if ($count === 0) {
            return [];
        }
        $buckets = array_fill(0, $count, []);

        if (! $keepGroups) {
            // Shuffle, then sort by age (and by school, to spread one) and deal round-robin.
            $dealt = $this->shuffle($teens, $seed)
                ->sortBy(fn (Registration $r) => $spreadSchools ? sprintf('%s|%03d', $r->consent_grant_id ?? 'z', $r->age ?? 0) : sprintf('%03d', $r->age ?? 0))
                ->values();
            foreach ($dealt as $i => $teen) {
                $buckets[$i % $count][] = $teen;
            }

            return $buckets;
        }

        // Biggest parts first, each to the team with the fewest; a new team when no team has room.
        $parts = collect($this->parts($teens, $max, $seed))->sortByDesc(fn ($p) => count($p))->values();
        foreach ($parts as $part) {
            $sizes = array_map('count', $buckets);
            $i = array_keys($sizes, min($sizes))[0];
            if ($sizes[$i] && $sizes[$i] + count($part) > $max) {
                $buckets[] = [];
                $i = count($buckets) - 1;
            }
            array_push($buckets[$i], ...$part);
        }

        return array_values(array_filter($buckets));
    }

    /** One team per group (split evenly when bigger than the maximum); teens with no group make teams of their own. */
    private function groupsAsTeams(Collection $teens, int $max, ?int $seed): array
    {
        $grouped = $teens->groupBy(fn (Registration $r) => $r->groupKey() ?? '');
        $teams = [];
        foreach ($grouped->sortKeys() as $key => $members) {
            if ($key === '') {
                continue;
            }
            array_push($teams, ...self::split($this->shuffle($members, $seed)->sortBy('age')->values()->all(), $max));
        }
        if ($grouped->has('')) {
            array_push($teams, ...self::split($this->shuffle($grouped[''], $seed)->values()->all(), $max));
        }

        return $teams;
    }

    /** Each group, split evenly when bigger than the maximum; everyone with no group is a part of one. */
    private function parts(Collection $teens, int $max, ?int $seed): array
    {
        $parts = [];
        foreach ($this->shuffle($teens, $seed)->groupBy(fn (Registration $r) => $r->groupKey() ?? 'solo:'.$r->id) as $members) {
            array_push($parts, ...self::split($members->values()->all(), $max));
        }

        return $parts;
    }

    /** n people into the fewest parts of at most $max, as even as can be (9 at most 8 → 5 and 4, not 8 and 1). */
    public static function split(array $people, int $max): array
    {
        $n = count($people);
        if ($n === 0) {
            return [];
        }
        $parts = (int) ceil($n / $max);
        $out = [];
        $offset = 0;
        for ($i = 0; $i < $parts; $i++) {
            $size = intdiv($n, $parts) + ($i < $n % $parts ? 1 : 0);
            $out[] = array_slice($people, $offset, $size);
            $offset += $size;
        }

        return $out;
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
