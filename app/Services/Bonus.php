<?php

namespace App\Services;

use App\Models\BonusEntry;
use App\Models\Event;
use App\Models\LightningRound;
use App\Models\PhaseLog;
use App\Models\Team;
use Illuminate\Support\Collection;

/**
 * Bonus challenges, fun points and badges: the fun layer. Fun points are a separate award and never touch
 * judging. Badges are computed from data every time, never handed out by a person.
 */
class Bonus
{
    /** The lightning round running now, if any. */
    public static function currentLightning(Event $event): ?LightningRound
    {
        return LightningRound::query()->where('event_id', $event->id)->where('ends_at', '>', now())->latest('id')->first();
    }

    /** Are step bonuses open right now? Only during phases marked "bonus challenges open". */
    public static function stepBonusesOpen(Event $event): bool
    {
        return (bool) (RunOfShow::state($event)['phase']['bonus'] ?? false);
    }

    public static function funPoints(Team $team): int
    {
        return (int) BonusEntry::query()->where('team_id', $team->id)->whereNotNull('ticked_at')->sum('points');
    }

    /** What the team's screens show: their bonus answers, the open lightning round, points and badges. */
    public static function teamState(Team $team, Event $event): array
    {
        $entries = BonusEntry::query()->where('team_id', $team->id)->get();
        $lightning = self::currentLightning($event);
        $mine = $lightning ? $entries->firstWhere('lightning_round_id', $lightning->id) : null;

        return [
            'steps' => (object) $entries->whereNotNull('step')->mapWithKeys(fn ($e) => [$e->step => ['text' => $e->text, 'ticked' => (bool) $e->ticked_at]])->all(),
            'open' => self::stepBonusesOpen($event),
            'lightning' => $lightning ? [
                'id' => $lightning->id,
                'prompt' => $lightning->promptText(),
                'remaining' => max(0, (int) now()->diffInSeconds($lightning->ends_at, false)),
                'answer' => $mine?->text,
            ] : null,
            'funPoints' => self::funPoints($team),
            'badges' => self::badges($team, $event),
        ];
    }

    /** Entries for adults to tick (mentor and organiser views). */
    public static function entries(Team $team): array
    {
        return BonusEntry::query()->with('lightning')->where('team_id', $team->id)->latest('id')->get()->map(fn (BonusEntry $e) => [
            'id' => $e->id,
            'what' => $e->lightning ? 'Lightning: '.$e->lightning->promptText() : self::stepBonusText($team, $e->step),
            'text' => $e->text,
            'ticked' => (bool) $e->ticked_at,
            'points' => $e->points,
            'flags' => $e->flags ?: [],
        ])->all();
    }

    public static function stepBonusText(Team $team, ?string $step): string
    {
        $s = collect(Deck::template($team->stream)['steps'])->firstWhere('key', $step);

        return $s['bonus'] ?? ($step ?? 'Bonus');
    }

    public static function pointsFor(BonusEntry $entry): int
    {
        $points = config('workspace.bonus_points');

        return (int) ($entry->lightning_round_id ? $points['lightning'] : $points['step']);
    }

    /* ------------------------------ Badges ------------------------------ */

    /** @return list<string> earned badge keys, in the order of config/workspace.php → badges */
    public static function badges(Team $team, ?Event $event = null): array
    {
        $event ??= Event::current();
        $steps = Deck::template($team->stream)['steps'];
        $answers = $team->deckAnswers()->get()->groupBy('step');
        $earned = [];

        if (self::onTheClock($event, $steps, $answers)) {
            $earned[] = 'on_the_clock';
        }

        $teens = $team->teens()->pluck('id');
        $authors = $team->cards()->whereNotNull('registration_id')->pluck('registration_id')->unique();
        if ($teens->isNotEmpty() && $teens->diff($authors)->isEmpty()) {
            $earned[] = 'everyones_voice';
        }

        if (self::plainWords($steps, $answers)) {
            $earned[] = 'plain_words';
        }

        $withBonus = collect($steps)->filter(fn ($s) => ! empty($s['bonus']))->pluck('key');
        $ticked = BonusEntry::query()->where('team_id', $team->id)->whereNotNull('step')->whereNotNull('ticked_at')->pluck('step');
        if ($withBonus->isNotEmpty() && $withBonus->diff($ticked)->isEmpty()) {
            $earned[] = 'bonus_hunter';
        }

        if (method_exists(Team::class, 'remixes') && $team->remixes()->exists()) {
            $earned[] = 'remix';
        }

        return $earned;
    }

    /** Every step finished before the phase that opened it ended. */
    private static function onTheClock(Event $event, array $steps, Collection $answers): bool
    {
        $ends = PhaseLog::query()->where('event_id', $event->id)->whereNotNull('ended_at')->get()->groupBy('phase_key');
        foreach ($steps as $step) {
            $phase = collect($event->phases())->first(fn ($p) => in_array($step['key'], $p['unlocks'], true));
            $end = $phase ? $ends->get($phase['key'])?->min('ended_at') : null;
            if (! $end) {
                return false; // its phase hasn't finished yet (or never ran)
            }
            $rows = $answers->get($step['key'], collect())->keyBy('field');
            foreach ($step['fields'] as $f) {
                $a = $rows->get($f['key']);
                if (! $a || trim((string) $a->value) === '') {
                    return false;
                }
                if (($a->first_filled_at ?? $a->created_at)->gt($end)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** Every text answer filled in and within its word limit. */
    private static function plainWords(array $steps, Collection $answers): bool
    {
        $any = false;
        foreach ($steps as $step) {
            $rows = $answers->get($step['key'], collect())->keyBy('field');
            foreach ($step['fields'] as $f) {
                if (($f['kind'] ?? 'text') !== 'text' || empty($f['words'])) {
                    continue;
                }
                $value = (string) $rows->get($f['key'])?->value;
                if (trim($value) === '' || Deck::words($value) > $f['words']) {
                    return false;
                }
                $any = true;
            }
        }

        return $any;
    }

    /** For the wall: fun points and badges per team, codes only. */
    public static function leaderboard(Event $event): array
    {
        return $event->teams()->orderBy('number')->get()->map(fn (Team $t) => [
            'team' => $t->label(),
            'points' => self::funPoints($t),
            'badges' => array_map(fn ($b) => config("workspace.badges.$b.label"), self::badges($t, $event)),
        ])->sortByDesc('points')->values()->all();
    }
}
