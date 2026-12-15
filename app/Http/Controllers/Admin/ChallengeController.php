<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\SiteContent;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The event builder's challenge step (ROADMAP-V5 B3 stage 2, DECISIONS 126): the tracks teams work on, the background
 * and resources they read first, and the event's own wording on the public pages. All of it is kept as the event's
 * overrides, so a deploy never resets it, and an event without any reads exactly as before.
 */
class ChallengeController extends Controller
{
    /** The override keys this page owns; it leaves every other override as it is. */
    private const KEYS = ['tracks', 'challenge_brief', 'copy'];

    public function edit(): Response
    {
        $event = Event::current();
        $used = $event->teams()->selectRaw('stream, count(*) as n')->groupBy('stream')->pluck('n', 'stream');
        $base = SiteContent::query()->whereIn('key', array_keys(SiteContent::EDITABLE))->pluck('value', 'key');

        return Inertia::render('Admin/Challenge', [
            'tracks' => array_map(fn ($t) => [...$t, 'teams' => (int) ($used[$t['key']] ?? 0)], $event->tracks()),
            'decks' => collect(Event::DECKS)->mapWithKeys(fn ($d) => [$d => [
                'label' => config("decks.$d.label"),
                'steps' => collect(config("decks.$d.steps"))->pluck('title')->filter()->values(),
            ]]),
            'background' => (string) $event->setting('challenge_brief.background', ''),
            'resources' => array_values((array) $event->setting('challenge_brief.resources', [])),
            'copy' => collect(SiteContent::EDITABLE)->flatMap(fn ($fields, $page) => collect($fields)->map(fn ($label, $field) => [
                'page' => $page,
                'field' => $field,
                'label' => $label,
                'value' => (string) $event->setting("copy.$page.$field", ''),
                'standard' => (string) ($base[$page][$field] ?? ''),
                'long' => $field === 'intro',
            ])->values())->values(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $event = Event::current();
        $data = $request->validate([
            'tracks' => ['required', 'array', 'min:1', 'max:8'],
            'tracks.*.key' => ['required', 'string', 'max:24', 'regex:/^[a-z0-9_]+$/', 'distinct'],
            'tracks.*.label' => ['required', 'string', 'max:80'],
            'tracks.*.question' => ['nullable', 'string', 'max:300'],
            'tracks.*.deck' => ['required', 'in:'.implode(',', Event::DECKS)],
            'background' => ['nullable', 'string', 'max:3000'],
            'resources' => ['nullable', 'array', 'max:10'],
            'resources.*.label' => ['required', 'string', 'max:100'],
            'resources.*.url' => ['required', 'url:https', 'max:500'],
            'copy' => ['nullable', 'array'],
            'copy.*' => ['nullable', 'array'],
            'copy.*.*' => ['nullable', 'string', 'max:600'],
        ], [
            'tracks.*.key.regex' => 'A track’s short name uses only small letters, numbers and _.',
            'tracks.*.key.distinct' => 'Two tracks have the same short name.',
            'tracks.*.label.required' => 'Each track needs a name.',
            'resources.*.url.url' => 'A resource link must start with https://.',
            'resources.*.label.required' => 'Each resource needs a name.',
        ]);

        $tracks = array_map(fn ($t) => [
            'key' => $t['key'],
            'label' => trim($t['label']),
            'question' => trim((string) ($t['question'] ?? '')),
            'deck' => $t['deck'],
        ], array_values($data['tracks']));

        // Teams already on a track keep it: it cannot be removed under them, nor moved to another deck's steps.
        $keys = array_column($tracks, 'key');
        $before = collect($event->tracks())->keyBy('key');
        $teams = $event->teams()->selectRaw('stream, count(*) as n')->groupBy('stream')->pluck('n', 'stream');
        foreach ($before as $key => $old) {
            $n = (int) ($teams[$key] ?? 0);
            if ($n === 0) {
                continue;
            }
            $now = collect($tracks)->firstWhere('key', $key);
            if (! $now) {
                throw ValidationException::withMessages(['tracks' => "{$n} ".($n === 1 ? 'team is' : 'teams are')." on {$old['label']}. Move them first, or keep the track."]);
            }
            if ($now['deck'] !== $old['deck']) {
                throw ValidationException::withMessages(['tracks' => "{$old['label']} has teams, so its steps stay as they are."]);
            }
        }

        $overrides = array_diff_key($event->overrides ?? [], array_flip(self::KEYS));
        // The single track the event started with needs no override: GenAlpha stays exactly as it was.
        $default = Event::defaultTrack((string) $event->setting('challenge', 'shape'));
        unset($default['own']);
        if ($tracks !== [$default]) {
            $overrides['tracks'] = $tracks;
        }
        $background = trim((string) ($data['background'] ?? ''));
        $resources = array_values(array_map(fn ($r) => ['label' => trim($r['label']), 'url' => $r['url']], $data['resources'] ?? []));
        if ($background !== '' || $resources !== []) {
            $overrides['challenge_brief'] = array_filter(['background' => $background, 'resources' => $resources]);
        }
        $copy = [];
        foreach (SiteContent::EDITABLE as $page => $fields) {
            foreach (array_keys($fields) as $field) {
                $text = trim((string) ($data['copy'][$page][$field] ?? ''));
                if ($text !== '') {
                    $copy[$page][$field] = $text;
                }
            }
        }
        if ($copy !== []) {
            $overrides['copy'] = $copy;
        }

        $changed = array_values(array_filter(self::KEYS, fn ($k) => ($overrides[$k] ?? null) !== (($event->overrides ?? [])[$k] ?? null)));
        $event->applyOverrides($overrides);
        Audit::record('event.challenge', $event->slug, ['changed' => $changed, 'tracks' => $keys]);

        return back()->with('success', $changed ? 'Challenge saved.' : 'Nothing to save: the challenge is as it was.');
    }
}
