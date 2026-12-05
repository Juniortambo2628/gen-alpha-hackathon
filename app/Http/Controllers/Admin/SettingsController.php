<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Score;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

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
    ];

    public function edit(): Response
    {
        $event = Event::current();
        $defaults = config('event');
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
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $event = Event::current();
        $defaults = config('event');
        $rules = [];
        foreach (self::FIELDS as $key => $rule) {
            $rules[str_replace('.', '_', $key)] = $rule;
        }
        foreach (array_keys($defaults['criteria']) as $k) {
            $rules["weight_$k"] = ['required', 'numeric', 'min:0', 'max:10'];
        }
        $data = $request->validate($rules);

        $overrides = [];
        foreach (array_keys(self::FIELDS) as $key) {
            $value = $data[str_replace('.', '_', $key)] ?? null;
            if (str_starts_with($key, 'capacity.')) {
                $value = (int) $value;
            }
            if ($key === 'ticket_note') {
                $value = trim((string) $value);
            }
            if ($value !== Arr::get($defaults, $key)) {
                Arr::set($overrides, $key, $value);
            }
        }
        $weightsBefore = collect($event->setting('criteria'))->map(fn ($c) => (float) $c['weight'])->all();
        foreach (array_keys($defaults['criteria']) as $k) {
            $w = (float) $data["weight_$k"];
            $w = fmod($w, 1.0) === 0.0 ? (int) $w : $w;
            if ($w != $defaults['criteria'][$k]['weight']) {
                Arr::set($overrides, "criteria.$k.weight", $w);
            }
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
                    $score->update(['total' => Score::weightedTotal($score->criteria ?? [], $criteria)]);
                }
            }
        });
        Event::forgetCurrent();

        return back()->with('success', 'Event settings saved.');
    }
}
