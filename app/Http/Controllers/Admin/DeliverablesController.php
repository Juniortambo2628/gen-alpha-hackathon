<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeckAnswer;
use App\Models\Event;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The event builder's deliverables step (ROADMAP-V5 B3 stage 3, DECISIONS 128): what each team hands in. Organisers
 * reword the deck steps, add steps of their own (words or a link), take out steps nobody has started, and switch the
 * prototype builder off. Kept as the event's `deliverables` override, so an event without one reads as before.
 */
class DeliverablesController extends Controller
{
    public const MAX_STEPS = 15;

    /** What a step of the organisers' own can ask for. */
    public const NEW_KINDS = ['text', 'link'];

    /** The slide a step of their own gets, by how many boxes it has. */
    private const SLIDES = [1 => 'statement', 2 => 'pair', 3 => 'steps'];

    public function edit(): Response
    {
        $event = Event::current();
        $answered = self::answered($event);
        $opens = [];
        foreach ($event->phases() as $p) {
            foreach ($p['unlocks'] as $k) {
                $opens[$k] ??= $p['title'];
            }
        }
        $tracks = collect($event->tracks());

        return Inertia::render('Admin/Deliverables', [
            'prototype' => $event->prototypeOn(),
            'prototypeStarted' => self::prototypeStarted($event, $answered),
            'decks' => array_map(fn ($deck) => [
                'key' => $deck,
                'label' => $tracks->where('deck', $deck)->pluck('label')->join(', '),
                'changed' => isset($event->overrides['deliverables']['decks'][$deck]),
                'steps' => array_map(fn ($s) => self::forForm($s, $answered[$deck][$s['key']] ?? 0, $opens[$s['key']] ?? null), $event->deckSteps($deck, true)),
                'standard' => array_map(fn ($s) => self::forForm($s, $answered[$deck][$s['key']] ?? 0, $opens[$s['key']] ?? null), self::baseSteps($event, $deck)),
            ], $event->usedDecks()),
            'maxSteps' => self::MAX_STEPS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $event = Event::current();
        $decks = $event->usedDecks();
        $data = $request->validate([
            'builder' => ['required', 'boolean'], // the prototype switch; a field named `prototype` is dropped by the page's form
            'decks' => ['required', 'array'],
            'decks.*' => ['array'],
            'decks.*.steps' => ['required', 'array', 'min:1', 'max:'.self::MAX_STEPS],
            'decks.*.steps.*.key' => ['required', 'string', 'max:24', 'regex:/^[a-z][a-z0-9_]*$/', 'not_in:rate', 'distinct'],
            'decks.*.steps.*.title' => ['required', 'string', 'max:80'],
            'decks.*.steps.*.prompt' => ['required', 'string', 'max:300'],
            'decks.*.steps.*.hint' => ['nullable', 'string', 'max:400'],
            'decks.*.steps.*.example' => ['nullable', 'string', 'max:300'],
            'decks.*.steps.*.bonus' => ['nullable', 'string', 'max:200'],
            'decks.*.steps.*.minutes' => ['required', 'integer', 'min:1', 'max:120'],
            'decks.*.steps.*.fields' => ['required', 'array', 'min:1', 'max:6'],
            'decks.*.steps.*.fields.*.key' => ['required', 'string', 'max:24', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            'decks.*.steps.*.fields.*.label' => ['required', 'string', 'max:80'],
            'decks.*.steps.*.fields.*.kind' => ['required', 'string', 'max:12'],
            'decks.*.steps.*.fields.*.words' => ['nullable', 'integer', 'min:1', 'max:200'],
            'decks.*.steps.*.fields.*.optional' => ['boolean'],
            'decks.*.steps.*.fields.*.options' => ['nullable', 'array', 'max:20'],
            'decks.*.steps.*.fields.*.options.*' => ['required', 'string', 'max:60', 'distinct'],
        ], [
            'decks.*.steps.*.title.required' => 'Each step needs a title.',
            'decks.*.steps.*.prompt.required' => 'Each step needs a question for the teams.',
            'decks.*.steps.*.minutes.*' => 'Each step needs a time from 1 to 120 minutes.',
            'decks.*.steps.*.key.distinct' => 'Two steps have the same short name.',
            'decks.*.steps.*.key.*' => 'A step’s short name starts with a letter and uses only small letters, numbers and _.',
            'decks.*.steps.*.fields.*.label.required' => 'Each box needs a label.',
            'decks.*.steps.*.fields.*.options.*.required' => 'A choice cannot be empty.',
            'decks.*.steps.*.fields.*.options.*.distinct' => 'Two choices are the same.',
        ]);
        if ($unknown = array_diff(array_keys($data['decks']), $decks)) {
            throw ValidationException::withMessages(['decks' => 'This event has no '.implode(', ', $unknown).' steps.']);
        }

        $answered = self::answered($event);
        $overrides = $event->overrides ?? [];
        $own = [];
        foreach ($decks as $deck) {
            $current = collect($event->deckSteps($deck, true))->keyBy('key');
            $steps = isset($data['decks'][$deck]) ? self::merge($deck, $data['decks'][$deck]['steps'], $current) : $current->values()->all();
            $kept = array_column($steps, 'key');
            if (! in_array('team', $kept, true) && $current->has('team')) {
                throw ValidationException::withMessages(["decks.$deck.steps" => 'The team step stays: its name is the deck’s title everywhere.']);
            }
            foreach ($current as $key => $step) {
                $n = $answered[$deck][$key] ?? 0;
                if ($n > 0 && ! in_array($key, $kept, true)) {
                    throw ValidationException::withMessages(["decks.$deck.steps" => "{$n} ".($n === 1 ? 'team has' : 'teams have')." started “{$step['title']}”, so it stays."]);
                }
            }
            if ($steps != self::baseSteps($event, $deck)) {
                $own[$deck] = $steps;
            }
        }
        $prototype = (bool) $data['builder'];
        if (! $prototype && $event->prototypeOn() && ($n = self::prototypeStarted($event, $answered)) > 0) {
            throw ValidationException::withMessages(['builder' => "{$n} ".($n === 1 ? 'team has' : 'teams have').' started the prototype, so it stays on.']);
        }

        unset($overrides['deliverables']);
        $deliverables = array_filter(['prototype' => $prototype === self::basePrototype($event) ? null : $prototype, 'decks' => $own ?: null], fn ($v) => $v !== null);
        if ($deliverables) {
            $overrides['deliverables'] = $deliverables;
        }
        $event->applyOverrides($overrides);

        // A phase can only open steps the decks still have: the run of show lets go of the rest (DECISIONS 128).
        $can = array_column($event->unlockables(), 'key');
        $dropped = [];
        $phases = array_map(function ($p) use ($can, &$dropped) {
            array_push($dropped, ...array_diff($p['unlocks'], $can));
            $p['unlocks'] = array_values(array_intersect($p['unlocks'], $can));

            return $p;
        }, $event->phases());
        if ($dropped) {
            $overrides['run_of_show'] = $phases;
            $event->applyOverrides($overrides);
        }
        Event::forgetCurrent();

        Audit::record('event.deliverables', $event->slug, ['prototype' => $prototype, 'decks' => array_keys($own), 'phases_let_go' => array_values(array_unique($dropped))]);

        return back()->with('success', $dropped
            ? 'Deliverables saved. The run of show no longer opens steps that are gone.'
            : 'Deliverables saved.');
    }

    /**
     * The submitted steps on top of the current ones. A step the event already has keeps its layout and its boxes'
     * kinds; only its words, time and the boxes' labels, limits and choices change. A new step gets 1 to 3 boxes of
     * words or links, and the slide that fits them.
     */
    private static function merge(string $deck, array $submitted, $current): array
    {
        $out = [];
        foreach (array_values($submitted) as $i => $in) {
            $old = $current->get($in['key']);
            $step = $old ?? ['key' => $in['key']];
            foreach (['title', 'prompt', 'hint', 'example', 'bonus'] as $k) {
                $v = trim((string) ($in[$k] ?? ''));
                if ($v === '') {
                    unset($step[$k]);
                } else {
                    $step[$k] = $v;
                }
            }
            $step['minutes'] = (int) $in['minutes'];
            if ($old) {
                $byKey = collect($in['fields'])->keyBy('key');
                $step['fields'] = array_map(function ($f) use ($byKey) {
                    $sent = $byKey->get($f['key']);

                    return $sent ? self::field($f, $sent) : $f;
                }, $old['fields']);
            } else {
                if (count($in['fields']) > 3) {
                    throw ValidationException::withMessages(["decks.$deck.steps.$i.fields" => 'A step of your own has up to 3 boxes.']);
                }
                $step['fields'] = array_map(function ($f) use ($deck, $i) {
                    if (! in_array($f['kind'], self::NEW_KINDS, true)) {
                        throw ValidationException::withMessages(["decks.$deck.steps.$i.fields" => 'A box of your own takes words or a link.']);
                    }

                    return self::field(['key' => $f['key'], 'kind' => $f['kind']], $f);
                }, array_values($in['fields']));
                $step = ['key' => $step['key'], 'slide' => self::SLIDES[count($step['fields'])]] + $step;
            }
            $out[] = $step;
        }

        return $out;
    }

    /** One box with the organisers' label, word limit, optional flag and (a choice) its options. */
    private static function field(array $f, array $in): array
    {
        $f['label'] = trim((string) $in['label']);
        $kind = $f['kind'] ?? 'text';
        if ($kind === 'text' && ! empty($in['words'])) {
            $f['words'] = (int) $in['words'];
        } elseif ($kind === 'text') {
            unset($f['words']);
        }
        if (! empty($in['optional'])) {
            $f['optional'] = true;
        } else {
            unset($f['optional']);
        }
        if ($kind === 'choice' && ! empty($in['options'])) {
            $f['options'] = array_values(array_map(fn ($o) => trim((string) $o), $in['options']));
        }

        return $f;
    }

    /** A step as the form edits it: its words and boxes, how many teams started it, and which phase opens it. */
    private static function forForm(array $s, int $answers, ?string $opensIn): array
    {
        return [
            'key' => $s['key'],
            'title' => $s['title'] ?? '',
            'prompt' => $s['prompt'] ?? '',
            'hint' => $s['hint'] ?? '',
            'example' => $s['example'] ?? '',
            'bonus' => $s['bonus'] ?? '',
            'minutes' => (int) ($s['minutes'] ?? 5),
            'prototype' => Event::isPrototypeStep($s),
            'fields' => array_map(fn ($f) => [
                'key' => $f['key'],
                'label' => $f['label'] ?? $f['key'],
                'kind' => $f['kind'] ?? 'text',
                'words' => $f['words'] ?? null,
                'optional' => ! empty($f['optional']),
                'options' => ($f['kind'] ?? 'text') === 'choice' ? array_values($f['options'] ?? []) : null,
            ], $s['fields'] ?? []),
            'answers' => $answers,
            'opensIn' => $opensIn,
        ];
    }

    /** deck => step => how many of the event's teams have an answer on it. */
    private static function answered(Event $event): array
    {
        $teams = $event->teams()->get(['id', 'stream']);
        $deckOf = $teams->mapWithKeys(fn ($t) => [$t->id => $event->track($t->stream)['deck'] ?? $t->stream]);
        $out = [];
        DeckAnswer::query()->whereIn('team_id', $teams->pluck('id'))->whereNotNull('value')
            ->selectRaw('team_id, step')->distinct()->get()
            ->each(function ($a) use ($deckOf, &$out) {
                $deck = $deckOf[$a->team_id] ?? null;
                if ($deck) {
                    $out[$deck][$a->step] = ($out[$deck][$a->step] ?? 0) + 1;
                }
            });

        return $out;
    }

    /**
     * A deck's steps before this page's changes: the event's base (a template's own steps, DECISIONS 130), else
     * config/decks.php. Saving the steps as they are there stores nothing.
     */
    private static function baseSteps(Event $event, string $deck): array
    {
        $own = $event->baseSettings()['deliverables']['decks'][$deck] ?? null;

        return is_array($own) && $own !== [] ? array_values($own) : (array) config("decks.$deck.steps");
    }

    /** Whether the base has the prototype builder on: a template can start with it off. */
    private static function basePrototype(Event $event): bool
    {
        return (bool) ($event->baseSettings()['deliverables']['prototype'] ?? true);
    }

    /** How many teams have started a prototype step, across the event's decks. */
    private static function prototypeStarted(Event $event, array $answered): int
    {
        $n = 0;
        foreach ($event->usedDecks() as $deck) {
            $most = 0; // a deck's teams, counted once however many prototype steps they started
            foreach ($event->deckSteps($deck, true) as $s) {
                if (Event::isPrototypeStep($s)) {
                    $most = max($most, $answered[$deck][$s['key']] ?? 0);
                }
            }
            $n += $most;
        }

        return $n;
    }
}
