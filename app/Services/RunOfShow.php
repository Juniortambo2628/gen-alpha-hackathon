<?php

namespace App\Services;

use App\Models\Event;
use App\Models\LiveState;

/** What every screen needs to show the shared clock. No personal data: safe to serve without a login. */
class RunOfShow
{
    public static function state(Event $event): array
    {
        $phases = $event->phases();
        $live = LiveState::for($event);
        $count = count($phases);
        $status = $live->status($count);
        $index = $live->phase_index;
        $phase = ($status === 'running' || $status === 'paused') ? $phases[$index] : null;

        return [
            'status' => $status,
            'version' => $live->version,
            'phaseIndex' => $phase ? $index : null,
            'phaseCount' => $count,
            'phase' => $phase ? [
                'key' => $phase['key'],
                'title' => $phase['title'],
                'minutes' => $phase['minutes'],
                'bonus' => $phase['bonus'],
                'unlocks' => $phase['unlocks'],
                'focus' => self::focus($phase, $index, $count),
            ] : null,
            'next' => $phase && isset($phases[$index + 1]) ? ['title' => $phases[$index + 1]['title']] : null,
            'duration' => $phase ? $phase['minutes'] * 60 + $live->extra_seconds : null,
            'remaining' => $phase ? $live->remaining($phase) : null,
            'unlocked' => self::unlocked($phases, $status, $index),
            'warningSeconds' => (int) $event->setting('warning_seconds', 120),
        ];
    }

    /**
     * Where a team works during a phase (DECISIONS 98), so screens can take people there when the phase changes:
     * `rate` for the clause warm-up, `deck` with the first deck step it opens, `ideas` for the welcome,
     * `vote` for the close, otherwise the deck (practising for the pitches). Worked out from what the phase opens,
     * so it still holds when organisers rename or reorder phases on Event settings.
     *
     * @return array{section: string, step: ?string}
     */
    public static function focus(array $phase, int $index, int $count): array
    {
        $unlocks = $phase['unlocks'] ?? [];
        if (in_array('rate', $unlocks, true)) {
            return ['section' => 'rate', 'step' => null];
        }
        if ($unlocks) {
            return ['section' => 'deck', 'step' => (string) $unlocks[0]];
        }
        if ($index === 0) {
            return ['section' => 'ideas', 'step' => null];
        }
        if (($phase['key'] ?? '') === 'close' || $index === $count - 1) {
            return ['section' => 'vote', 'step' => null];
        }

        return ['section' => 'deck', 'step' => null];
    }

    /** Everything unlocked by the phases started so far (it stays open once opened). */
    public static function unlocked(array $phases, string $status, ?int $index): array
    {
        if ($status === 'idle') {
            return [];
        }
        $upTo = $status === 'finished' ? count($phases) - 1 : $index;
        $keys = [];
        foreach (array_slice($phases, 0, $upTo + 1) as $p) {
            array_push($keys, ...$p['unlocks']);
        }

        return array_values(array_unique($keys));
    }

    /**
     * Work still open in the current phase (ROADMAP-V5 A4), so Next can ask before it moves on:
     * teams that have not finished the deck steps this phase opened, or (the warm-up) not rated any rule.
     *
     * @return array{teams: int, of: int, what: list<string>}|null null when the phase opens nothing to finish
     */
    public static function openWork(Event $event): ?array
    {
        $state = self::state($event);
        if (! $state['phase'] || ! $state['phase']['unlocks']) {
            return null;
        }
        $unlocks = $state['phase']['unlocks'];
        $teams = $event->teams()->whereHas('members')->with('deckAnswers')->withCount('ratings')->get();
        $open = 0;
        $what = [];
        foreach ($teams as $team) {
            $tpl = Deck::template($team->stream);
            $steps = collect($tpl['steps'])->whereIn('key', $unlocks);
            $answers = [];
            foreach ($team->deckAnswers as $a) {
                $answers[$a->step][$a->field] = ['value' => $a->value];
            }
            $missing = $steps->reject(fn ($s) => Deck::stepDone($s, $answers))->pluck('title')->all();
            if (in_array('rate', $unlocks, true) && $team->rates() && $team->ratings_count === 0) {
                $missing[] = 'rating the rules';
            }
            if ($missing) {
                $open++;
                array_push($what, ...$missing);
            }
        }

        return ['teams' => $open, 'of' => $teams->count(), 'what' => array_values(array_unique($what))];
    }

    public static function isUnlocked(Event $event, string $key): bool
    {
        return in_array($key, self::state($event)['unlocked'], true);
    }
}
