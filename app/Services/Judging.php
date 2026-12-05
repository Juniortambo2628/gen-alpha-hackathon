<?php

namespace App\Services;

use App\Models\CalibrationScore;
use App\Models\Event;
use Illuminate\Support\Collection;

/**
 * Judging on the decks: the practice (calibration) deck, and how far apart judges are.
 */
class Judging
{
    /** The practice deck, shaped like Deck::full() so the same slide renderer shows it. */
    public static function calibrationDeck(): array
    {
        $cal = config('decks.calibration');
        $tpl = Deck::template($cal['stream']);
        $answers = [];
        foreach ($cal['answers'] as $step => $fields) {
            foreach ($fields as $field => $value) {
                if ($value === '@clause') {
                    $value = collect($tpl['steps'])->firstWhere('key', $step)['fields'][0]['options'][0] ?? '';
                }
                $answers[$step][$field] = ['value' => $value, 'version' => 0, 'words' => Deck::words($value)];
            }
        }

        return [
            'team' => ['id' => 0, 'number' => 0, 'stream' => $cal['stream'], 'label' => $cal['label']],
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
            if ($s['min'] !== null && $s['max'] - $s['min'] >= $threshold) {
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
