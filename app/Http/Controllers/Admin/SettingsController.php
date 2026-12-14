<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Score;
use App\Services\BackupService;
use App\Services\Judging;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The facts Lawyers Hub still has to confirm, editable by organisers without a deploy.
 * Changes are stored as overrides on top of config/event.php and survive deploys.
 */
class SettingsController extends Controller
{
    /** Editable keys (dot notation) and how to validate them. */
    private const FIELDS = [
        'ticket_note' => ['nullable', 'string', 'max:300'],
        'grand_finale_time' => ['required', 'date_format:H:i'],
        'toto_tank_time' => ['required', 'date_format:H:i'],
        'capacity.teens' => ['required', 'integer', 'min:1', 'max:1000'],
        'capacity.adults' => ['required', 'integer', 'min:1', 'max:1000'],
        'capacity.teams' => ['required', 'integer', 'min:1', 'max:100'],
        'kiswahili' => ['nullable', 'boolean'],
        'french' => ['nullable', 'boolean'],
        // Who may consent (DECISIONS 109)
        'consent.school' => ['nullable', 'boolean'],
        'consent.self' => ['nullable', 'boolean'],
        'consent.age_of_majority' => ['nullable', 'integer', 'between:16,21'], // left out: unchanged
    ];

    public function edit(): Response
    {
        $event = Event::current();
        $defaults = $event->baseSettings(); // the event's own base (DECISIONS 125), config/event.php for GenAlpha
        $overrides = $event->overrides ?? [];

        $fields = [];
        foreach (array_keys(self::FIELDS) as $key) {
            $fields[$key] = [
                'value' => $event->setting($key),
                'default' => Arr::get($defaults, $key),
                'changed' => Arr::has($overrides, $key),
            ];
        }

        return Inertia::render('Admin/Settings', [
            'fields' => $fields,
            'criteria' => collect($event->setting('criteria'))->map(fn ($c, $k) => [
                'key' => $k,
                'label' => $c['label'],
                'weight' => $c['weight'],
                'default' => $defaults['criteria'][$k]['weight'] ?? 1,
                'changed' => Arr::has($overrides, "criteria.$k.weight"),
            ])->values(),
            'scored' => Score::query()->count(),
            'phases' => $event->phases(),
            'phasesChanged' => Arr::has($overrides, 'run_of_show'),
            'backups' => [
                'last' => BackupService::status(),
                'files' => collect(app(BackupService::class)->list())->take(7)->map(fn ($b) => [
                    'name' => $b['name'],
                    'size' => max(1, (int) round($b['size'] / 1024)).' KB',
                    'at' => Carbon::parse($b['at'])->timezone(config('app.timezone'))->format('D j M, H:i'),
                ])->values(),
                'canDownload' => Gate::allows('see-names'),
            ],
            'unlockables' => self::unlockables($event),
            // The default phases open only steps the event still has (DECISIONS 128).
            'defaultPhases' => array_map(fn ($p) => [...$p, 'unlocks' => array_values(array_intersect($p['unlocks'], array_column($event->unlockables(), 'key')))], self::cleanPhases($defaults['run_of_show'])),
        ]);
    }

    /**
     * What a phase can unlock: the event's own steps (DECISIONS 128), and anything a phase opens already, so a save
     * never fails over a step the form cannot show. Deliverables lets go of steps that are gone.
     *
     * @return list<array{key: string, label: string}>
     */
    private static function unlockables(Event $event): array
    {
        $out = $event->unlockables();
        $have = array_column($out, 'key');
        foreach ($event->phases() as $p) {
            foreach (array_diff($p['unlocks'], $have) as $k) {
                $out[] = ['key' => $k, 'label' => $k];
                $have[] = $k;
            }
        }

        return $out;
    }

    private static function cleanPhases(array $phases): array
    {
        $used = [];
        $out = [];
        foreach (array_values($phases) as $i => $p) {
            $key = (string) ($p['key'] ?? '') ?: 'phase_'.($i + 1);
            while (in_array($key, $used, true)) {
                $key .= '_'.($i + 1);
            }
            $used[] = $key;
            $out[] = [
                'key' => $key,
                'title' => trim((string) $p['title']),
                'minutes' => (int) $p['minutes'],
                'unlocks' => array_values(array_unique((array) ($p['unlocks'] ?? []))),
                'bonus' => (bool) ($p['bonus'] ?? false),
            ];
        }

        return $out;
    }

    public function update(Request $request): RedirectResponse
    {
        $event = Event::current();
        $defaults = $event->baseSettings(); // the event's own base (DECISIONS 125), config/event.php for GenAlpha
        $rules = [];
        foreach (self::FIELDS as $key => $rule) {
            $rules[str_replace('.', '_', $key)] = $rule;
        }
        foreach (array_keys($defaults['criteria']) as $k) {
            $rules["weight_$k"] = ['required', 'numeric', 'min:0', 'max:10'];
        }
        $rules['phases'] = ['required', 'array', 'min:1', 'max:20'];
        $rules['phases.*.key'] = ['nullable', 'string', 'max:32', 'regex:/^[a-z0-9_]*$/'];
        $rules['phases.*.title'] = ['required', 'string', 'max:80'];
        $rules['phases.*.minutes'] = ['required', 'integer', 'min:1', 'max:180'];
        $rules['phases.*.bonus'] = ['boolean'];
        $rules['phases.*.unlocks'] = ['array'];
        $rules['phases.*.unlocks.*'] = ['string', Rule::in(array_column(self::unlockables($event), 'key'))];
        $data = $request->validate($rules, [
            'phases.*.title.required' => 'Each phase needs a title.',
            'phases.*.minutes.*' => 'Each phase needs a length from 1 to 180 minutes.',
        ]);

        // This form owns its fields, the weights and the run of show; every other override (such as the
        // challenge's, DECISIONS 126) is kept as it is.
        $overrides = $event->overrides ?? [];
        Arr::forget($overrides, [...array_keys(self::FIELDS), 'run_of_show']);
        foreach (array_keys($overrides['criteria'] ?? []) as $k) {
            Arr::forget($overrides, "criteria.$k.weight");
        }
        $overrides = self::dropEmpty($overrides);
        foreach (array_keys(self::FIELDS) as $key) {
            $value = $data[str_replace('.', '_', $key)] ?? null;
            if ($key === 'consent.age_of_majority' && $value === null) {
                $value = (int) $event->setting($key, 18);
            }
            if (in_array($key, ['consent.school', 'consent.self'], true) && ! array_key_exists(str_replace('.', '_', $key), $data)) {
                $value = (bool) $event->setting($key, true); // a form without the switch leaves it as it is
            }
            if (str_starts_with($key, 'capacity.') || $key === 'consent.age_of_majority') {
                $value = (int) $value;
            }
            if (in_array($key, ['kiswahili', 'french', 'consent.school', 'consent.self'], true)) {
                $value = (bool) $value;
            }
            if ($key === 'ticket_note') {
                $value = trim((string) $value);
            }
            if ($value !== Arr::get($defaults, $key)) {
                Arr::set($overrides, $key, $value);
            }
        }
        $before = $event->overrides ?? [];
        $weightsBefore = collect($event->setting('criteria'))->map(fn ($c) => (float) $c['weight'])->all();
        foreach (array_keys($defaults['criteria']) as $k) {
            $w = (float) $data["weight_$k"];
            $w = fmod($w, 1.0) === 0.0 ? (int) $w : $w;
            if ($w != $defaults['criteria'][$k]['weight']) {
                Arr::set($overrides, "criteria.$k.weight", $w);
            }
        }
        $phases = self::cleanPhases($data['phases']);
        if ($phases !== self::cleanPhases($defaults['run_of_show'])) {
            $overrides['run_of_show'] = $phases;
        }
        if (array_sum(array_map(fn ($k) => (float) $data["weight_$k"], array_keys($defaults['criteria']))) <= 0) {
            return back()->withErrors(['weights' => 'At least one criterion needs a weight above 0.']);
        }

        DB::transaction(function () use ($event, $overrides, $weightsBefore) {
            $event->applyOverrides($overrides);
            $criteria = $event->setting('criteria');
            $weightsAfter = collect($criteria)->map(fn ($c) => (float) $c['weight'])->all();
            if ($weightsAfter !== $weightsBefore) {
                // Totals are stored per score, so recalculate them with the new weights.
                foreach (Score::query()->get() as $score) {
                    Judging::retotal($score, $event);
                }
            }
        });
        Event::forgetCurrent();
        Audit::record('settings.update', null, ['changed' => self::changedKeys($before, $overrides)]);

        return back()->with('success', 'Event settings saved.');
    }

    /** Removes the maps left empty once a form's own keys are taken out, such as `consent` with no change left. */
    private static function dropEmpty(array $o): array
    {
        foreach ($o as $k => $v) {
            if (is_array($v) && ! array_is_list($v)) {
                $v = $o[$k] = self::dropEmpty($v);
            }
            if ($v === []) {
                unset($o[$k]);
            }
        }

        return $o;
    }

    /** Which settings this save changed, as dotted keys (the run of show counts as one). */
    private static function changedKeys(array $before, array $after): array
    {
        $flat = fn (array $o) => Arr::dot(Arr::except($o, 'run_of_show')) + ['run_of_show' => json_encode($o['run_of_show'] ?? null)];
        $a = $flat($before);
        $b = $flat($after);

        return collect(array_keys($a + $b))
            ->filter(fn ($k) => ($a[$k] ?? null) !== ($b[$k] ?? null))
            ->values()->all();
    }

    /** Roadmap v3, J7: a backup now, on top of the nightly one. */
    public function backupNow(BackupService $backups): RedirectResponse
    {
        try {
            $path = $backups->run();
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'The backup failed: '.$e->getMessage());
        }
        Audit::record('backup.run', basename($path));

        return back()->with('success', 'Backup written and checked.');
    }

    /** Backups hold names and guardian numbers, so only the Safeguarding Lead downloads them. */
    public function backupDownload(BackupService $backups, string $name): BinaryFileResponse
    {
        $path = $backups->path($name);
        abort_unless($path, 404);
        Audit::record('backup.download', $name);

        return response()->download($path, $name, ['Content-Type' => 'application/zip']);
    }
}
