<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Score;
use App\Models\User;
use App\Services\Judging;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The event builder's judging and teams steps (ROADMAP-V5 B3 stage 4, DECISIONS 129): the criteria and their weights,
 * the judging panels, the pitch round, People's Choice, and how teams are made (size, the way, adults and mentors).
 * Kept as the event's overrides; an event without them reads exactly as before.
 */
class JudgingController extends Controller
{
    /** The override keys this page owns; it leaves every other override as it is. */
    private const KEYS = ['criteria', 'pitch_criteria', 'panels', 'shortlist', 'pitch_share', 'peoples_choice', 'team_size', 'adults_per_team', 'mentors_per_team', 'team_way', 'team_mix'];

    /** How teams are made, as the Make teams dialog offers it. */
    public const WAYS = ['random', 'groups', 'empty'];

    public const MIXES = ['mix', 'keep', 'spread'];

    public function edit(): Response
    {
        $event = Event::current();
        $used = self::scored($event);
        $panels = Judging::panels($event);
        $judges = User::query()->withRole('judge', $event)->whereNull('disabled_at')->get(['id', 'judge_lens']);

        return Inertia::render('Admin/Judging', [
            'panels' => collect($panels)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'judges' => $judges->where('judge_lens', $key)->count()])->values(),
            'judgesOnNoPanel' => $judges->filter(fn ($j) => ! isset($panels[$j->judge_lens ?? '']))->count(),
            'criteria' => collect($event->setting('criteria', []))->map(fn ($c, $k) => [
                'key' => $k, 'label' => $c['label'], 'hint' => $c['hint'] ?? '', 'weight' => $c['weight'], 'lens' => $c['lens'] ?? 'all', 'scored' => $used['deck'][$k] ?? 0,
            ])->values(),
            'pitchCriteria' => collect($event->setting('pitch_criteria', []))->map(fn ($c, $k) => [
                'key' => $k, 'label' => $c['label'], 'hint' => $c['hint'] ?? '', 'weight' => $c['weight'], 'scored' => $used['pitch'][$k] ?? 0,
            ])->values(),
            'shortlist' => (int) $event->setting('shortlist', 5),
            'pitchShare' => (int) round(100 * (float) $event->setting('pitch_share', 0.5)),
            'peoplesChoice' => $event->peoplesChoiceOn(),
            'teams' => [
                'min' => (int) $event->setting('team_size.min', 1),
                'max' => (int) $event->setting('team_size.max', 8),
                'adults' => (int) $event->setting('adults_per_team', 4),
                'mentors' => (int) $event->setting('mentors_per_team', 0),
                'way' => $event->setting('team_way', 'random'),
                'mix' => $event->setting('team_mix', 'mix'),
            ],
            'scores' => Score::query()->whereIn('team_id', $event->teams()->select('id'))->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $event = Event::current();
        $key = ['required', 'string', 'max:24', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'];
        $data = $request->validate([
            'panels' => ['present', 'array', 'max:4'],
            'panels.*.key' => [...$key, 'not_in:all'],
            'panels.*.label' => ['required', 'string', 'max:40'],
            'criteria' => ['required', 'array', 'min:1', 'max:12'],
            'criteria.*.key' => $key,
            'criteria.*.label' => ['required', 'string', 'max:60'],
            'criteria.*.hint' => ['nullable', 'string', 'max:200'],
            'criteria.*.weight' => ['required', 'numeric', 'min:0', 'max:10'],
            'criteria.*.lens' => ['required', 'string', 'max:24'],
            'pitch_criteria' => ['required', 'array', 'min:1', 'max:8'],
            'pitch_criteria.*.key' => $key,
            'pitch_criteria.*.label' => ['required', 'string', 'max:60'],
            'pitch_criteria.*.hint' => ['nullable', 'string', 'max:200'],
            'pitch_criteria.*.weight' => ['required', 'numeric', 'min:0', 'max:10'],
            'shortlist' => ['required', 'integer', 'min:1', 'max:20'],
            'pitch_share' => ['required', 'integer', 'min:0', 'max:100'],
            'peoples_choice' => ['required', 'boolean'],
            'team_min' => ['required', 'integer', 'min:1', 'max:20'],
            'team_max' => ['required', 'integer', 'min:1', 'max:20', 'gte:team_min'],
            'adults_per_team' => ['required', 'integer', 'min:0', 'max:10'],
            'mentors_per_team' => ['required', 'integer', 'min:0', 'max:10'],
            'team_way' => ['required', Rule::in(self::WAYS)],
            'team_mix' => ['required', Rule::in(self::MIXES)],
        ], [
            'panels.*.key.distinct' => 'Two panels have the same short name.',
            'panels.*.label.required' => 'Each panel needs a name.',
            'criteria.*.key.distinct' => 'Two criteria have the same short name.',
            'pitch_criteria.*.key.distinct' => 'Two pitch criteria have the same short name.',
            '*.*.key.regex' => 'A short name starts with a letter and uses only small letters, numbers and _.',
            'criteria.*.label.required' => 'Each criterion needs a name.',
            'pitch_criteria.*.label.required' => 'Each criterion needs a name.',
            'criteria.*.weight.*' => 'A weight is from 0 to 10.',
            'pitch_criteria.*.weight.*' => 'A weight is from 0 to 10.',
            'team_max.gte' => 'The largest team cannot be smaller than the smallest.',
        ]);

        $panels = array_map(fn ($p) => ['key' => $p['key'], 'label' => trim($p['label'])], array_values($data['panels']));
        $panelKeys = array_column($panels, 'key');
        $criteria = [];
        foreach (array_values($data['criteria']) as $i => $c) {
            if ($c['lens'] !== 'all' && ! in_array($c['lens'], $panelKeys, true)) {
                throw ValidationException::withMessages(["criteria.$i.lens" => 'Pick a panel this event has, or everyone.']);
            }
            $criteria[] = self::criterion($c, true);
        }
        $pitch = array_map(fn ($c) => self::criterion($c, false), array_values($data['pitch_criteria']));
        foreach (['criteria' => $criteria, 'pitch_criteria' => $pitch] as $field => $list) {
            if (array_sum(array_column($list, 'weight')) <= 0) {
                throw ValidationException::withMessages([$field => 'At least one criterion needs a weight above 0.']);
            }
        }

        // What judges already did stays: a criterion with scores, or a panel with judges on it, is not taken away.
        $used = self::scored($event);
        foreach (['deck' => [$criteria, 'criteria'], 'pitch' => [$pitch, 'pitch_criteria']] as $round => [$list, $field]) {
            foreach ($used[$round] as $k => $n) {
                if (! in_array($k, array_column($list, 'key'), true)) {
                    $label = $event->setting("$field.$k.label", $k);
                    throw ValidationException::withMessages([$field => "{$n} ".($n === 1 ? 'score uses' : 'scores use')." “{$label}”, so it stays."]);
                }
            }
        }
        foreach (Judging::panels($event) as $k => $label) {
            $n = in_array($k, $panelKeys, true) ? 0 : User::query()->withRole('judge', $event)->whereNull('disabled_at')->where('judge_lens', $k)->count();
            if ($n > 0) {
                throw ValidationException::withMessages(['panels' => "{$n} ".($n === 1 ? 'judge is' : 'judges are')." on {$label}. Move them on Staff accounts first, or keep the panel."]);
            }
        }

        $base = $event->baseSettings();
        $overrides = Arr::except($event->overrides ?? [], self::KEYS);
        $set = function (string $key, mixed $value, mixed $default) use (&$overrides) {
            if ($value != $default) {
                $overrides[$key] = $value;
            }
        };
        $set('criteria', $criteria, self::listOf($base['criteria'] ?? [], true));
        $set('pitch_criteria', $pitch, self::listOf($base['pitch_criteria'] ?? [], false));
        $defaultPanels = array_map(fn ($k, $l) => ['key' => $k, 'label' => $l], array_keys(Judging::LENSES), Judging::LENSES);
        $set('panels', $panels, is_array($base['panels'] ?? null) ? $base['panels'] : $defaultPanels);
        $set('shortlist', (int) $data['shortlist'], (int) ($base['shortlist'] ?? 5));
        $share = round($data['pitch_share'] / 100, 2);
        $set('pitch_share', $share, (float) ($base['pitch_share'] ?? 0.5));
        $set('peoples_choice', (bool) $data['peoples_choice'], (bool) ($base['peoples_choice'] ?? true));
        $set('team_size', ['min' => (int) $data['team_min'], 'max' => (int) $data['team_max']], $base['team_size'] ?? ['min' => 1, 'max' => 8]);
        $set('adults_per_team', (int) $data['adults_per_team'], (int) ($base['adults_per_team'] ?? 4));
        $set('mentors_per_team', (int) $data['mentors_per_team'], (int) ($base['mentors_per_team'] ?? 0));
        $set('team_way', $data['team_way'], $base['team_way'] ?? 'random');
        $set('team_mix', $data['team_mix'], $base['team_mix'] ?? 'mix');

        $before = [$event->setting('criteria'), $event->setting('pitch_criteria')];
        $changed = array_values(array_filter(self::KEYS, fn ($k) => ($overrides[$k] ?? null) != (($event->overrides ?? [])[$k] ?? null)));
        DB::transaction(function () use ($event, $overrides, $before) {
            $event->applyOverrides($overrides);
            if ([$event->setting('criteria'), $event->setting('pitch_criteria')] != $before) {
                // Totals are stored per score, so recalculate this event's with the new criteria and weights.
                foreach (Score::query()->whereIn('team_id', $event->teams()->select('id'))->get() as $score) {
                    Judging::retotal($score, $event);
                }
            }
        });
        Event::forgetCurrent();
        Audit::record('event.judging', $event->slug, ['changed' => $changed]);

        return back()->with('success', $changed ? 'Judging and teams saved.' : 'Nothing to save: judging and teams are as they were.');
    }

    /** One criterion as stored: a list entry with its key, name, weight, panel (deck round only) and hint. */
    private static function criterion(array $c, bool $deck): array
    {
        $w = (float) $c['weight'];

        return array_filter([
            'key' => $c['key'],
            'label' => trim($c['label']),
            'weight' => fmod($w, 1.0) === 0.0 ? (int) $w : $w,
            'lens' => $deck ? $c['lens'] : null,
            'hint' => trim((string) ($c['hint'] ?? '')),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** config/event.php's keyed criteria in the stored list shape, to tell whether the organisers changed them. */
    private static function listOf(array $keyed, bool $deck): array
    {
        return array_map(fn ($k, $c) => self::criterion(['key' => $k, 'lens' => $c['lens'] ?? 'all'] + $c, $deck), array_keys($keyed), $keyed);
    }

    /** round => criterion => how many of this event's scores have it. */
    private static function scored(Event $event): array
    {
        $out = ['deck' => [], 'pitch' => []];
        Score::query()->whereIn('team_id', $event->teams()->select('id'))->get(['round', 'criteria'])->each(function ($s) use (&$out) {
            $round = $s->round === 'pitch' ? 'pitch' : 'deck';
            foreach (array_keys($s->criteria ?? []) as $k) {
                $out[$round][$k] = ($out[$round][$k] ?? 0) + 1;
            }
        });

        return $out;
    }
}
