<?php

namespace App\Services;

use App\Models\CalibrationScore;
use App\Models\Event;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Judging on the decks: the practice (calibration) deck, and how far apart judges are.
 */
class Judging
{
    public const LENSES = ['law' => 'Law (legal judges)', 'tech' => 'Tech (tech judges)'];

    /**
     * The event's judging panels (DECISIONS 129): key => name. A judge on a panel scores its criteria and the shared
     * ones; a judge on no panel, or on one this event does not have, scores everything. GenAlpha's are law and tech.
     */
    public static function panels(Event $event): array
    {
        $set = $event->setting('panels');

        return is_array($set) ? collect($set)->pluck('label', 'key')->all() : self::LENSES; // [] is no panels
    }

    /**
     * The criteria a judge scores in a round. Deck round: the criteria for their lens plus the shared ones
     * (a judge with no lens scores all). Pitch round: the pitch criteria, for everyone.
     *
     * @return array<string, array{label:string, weight:float|int, lens?:string, hint?:string}>
     */
    public static function criteriaFor(Event $event, ?User $judge, string $round = 'deck'): array
    {
        if ($round === 'pitch') {
            return $event->setting('pitch_criteria', []);
        }
        $lens = $judge?->judge_lens;

        if ($lens && ! isset(self::panels($event)[$lens])) {
            $lens = null; // a panel this event does not have
        }

        return array_filter($event->setting('criteria', []), fn ($c) => ! $lens || in_array($c['lens'] ?? 'all', ['all', $lens], true));
    }

    /**
     * Every team's standing. Deck score: the average of the judges' deck totals (each out of 100 over the
     * criteria that judge scored). Final score for a shortlisted team: deck and pitch, `pitch_share` for the pitch.
     *
     * @return Collection<int, array{team:Team, deck:float|null, deckJudges:int, pitch:float|null, pitchJudges:int, final:float|null, shortlisted:bool}>
     */
    public static function standings(Event $event): Collection
    {
        $share = (float) $event->setting('pitch_share', 0.5);
        $teams = $event->teams()->with('scores')->orderBy('number')->get();

        return $teams->map(function (Team $t) use ($share) {
            $deck = $t->scores->where('round', 'deck');
            $pitch = $t->scores->where('round', 'pitch');
            $d = $deck->count() ? round($deck->avg('total'), 1) : null;
            $p = $pitch->count() ? round($pitch->avg('total'), 1) : null;
            $final = $t->shortlisted_at && $d !== null && $p !== null ? round($d * (1 - $share) + $p * $share, 1) : null;

            return ['team' => $t, 'deck' => $d, 'deckJudges' => $deck->count(), 'pitch' => $p, 'pitchJudges' => $pitch->count(), 'final' => $final, 'shortlisted' => (bool) $t->shortlisted_at];
        })->sortByDesc(fn ($r) => [$r['final'] ?? -1, $r['deck'] ?? -1])->values();
    }

    /** The top teams on the deck scores, `shortlist` of them (ties keep the lower team number). */
    public static function suggestedShortlist(Event $event): Collection
    {
        return self::standings($event)->filter(fn ($r) => $r['deck'] !== null)
            ->sortBy([fn ($a, $b) => $b['deck'] <=> $a['deck'], fn ($a, $b) => $a['team']->number <=> $b['team']->number])
            ->take((int) $event->setting('shortlist', 5))->pluck('team');
    }

    /** Recomputes a saved score's total, for when weights change. */
    public static function retotal(Score $score, Event $event): void
    {
        $criteria = $score->round === 'pitch' ? $event->setting('pitch_criteria', []) : $event->setting('criteria', []);
        $score->update(['total' => Score::weightedTotal($score->criteria ?? [], array_intersect_key($criteria, $score->criteria ?? []))]);
    }

    /** Whether judges score GenAlpha's practice deck first: off for an event made from another template (DECISIONS 130). */
    public static function calibrationOn(Event $event): bool
    {
        return $event->setting('calibration', true) !== false;
    }

    /** The practice deck, shaped like Deck::full() so the same slide renderer shows it. */
    public static function calibrationDeck(): array
    {
        $cal = config('decks.calibration');
        $tpl = Deck::template($cal['stream']);
        $answers = [];
        foreach ($cal['answers'] as $step => $fields) {
            foreach ($fields as $field => $value) {
                if (is_array($value)) {
                    $value = json_encode($value, JSON_UNESCAPED_UNICODE); // prototype answers are JSON
                }
                if ($value === '@clause') {
                    $value = collect($tpl['steps'])->firstWhere('key', $step)['fields'][0]['options'][0] ?? '';
                }
                $answers[$step][$field] = ['value' => $value, 'version' => 0, 'words' => Deck::words($value)];
            }
        }

        return [
            'team' => ['id' => 0, 'number' => 0, 'stream' => $cal['stream'], 'label' => $cal['label'], 'persona' => config('decks.personas.0')],
            'title' => $answers['team']['name']['value'] ?? $cal['label'],
            'template' => $tpl,
            'answers' => (object) $answers,
            'done' => count(array_filter($tpl['steps'], fn ($s) => Deck::stepDone($s, $answers))),
            'steps' => count($tpl['steps']),
        ];
    }

    /**
     * For each criterion: the lowest and highest score and every score given (in no particular order).
     *
     * @param  Collection<int, array<string,int>>  $scores  each judge's criteria
     * @return array<string, array{min:int|null, max:int|null, values:list<int>}>
     */
    public static function spread(Collection $scores, array $criteria): array
    {
        $out = [];
        foreach (array_keys($criteria) as $k) {
            $values = $scores->map(fn ($c) => isset($c[$k]) ? (int) $c[$k] : null)->filter(fn ($v) => $v !== null)->sort()->values()->all();
            $out[$k] = ['min' => $values ? min($values) : null, 'max' => $values ? max($values) : null, 'values' => $values];
        }

        return $out;
    }

    /** Criteria where judges are at least `spread_alert` points apart. */
    public static function alerts(Collection $scores, array $criteria, ?int $threshold = null): array
    {
        $threshold ??= (int) Event::current()->setting('spread_alert', 2);
        $alerts = [];
        foreach (self::spread($scores, $criteria) as $k => $s) {
            if ($s['min'] !== null && $threshold <= $s['max'] - $s['min']) {
                $alerts[] = ['key' => $k, 'label' => $criteria[$k]['label'], 'min' => $s['min'], 'max' => $s['max']];
            }
        }

        return $alerts;
    }

    public static function calibrationScores(Event $event): Collection
    {
        return CalibrationScore::query()->with('judge')->where('event_id', $event->id)->orderBy('id')->get();
    }
}
