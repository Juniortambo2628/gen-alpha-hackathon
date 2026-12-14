<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConsentGrant;
use App\Models\Event;
use App\Models\Registration;
use App\Services\ConsentPaths;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The event builder's consent step (ROADMAP-V5 B3 stage 5, DECISIONS 130): who may consent (the parent's link is
 * always on; a school for its students; adults for themselves), the age of majority, and the organisers' own words on
 * each consent page. The words in force are saved with each consent, so what someone agreed to can be shown later.
 */
class ConsentSetupController extends Controller
{
    public const PATHS = ['guardian', 'school', 'self'];

    public const MAX_WORDS = 1200; // characters of the organisers' own words, per path

    public function edit(): Response
    {
        $event = Event::current();

        return Inertia::render('Admin/Consent', [
            'school' => ConsentPaths::schoolOn($event),
            'self' => ConsentPaths::selfOn($event),
            'ageOfMajority' => ConsentPaths::ageOfMajority($event),
            'wording' => collect(self::PATHS)->mapWithKeys(fn ($p) => [$p => ConsentPaths::wording($p, $event) ?? ''])->all(),
            'used' => [
                'school' => ConsentGrant::query()->where('event_id', $event->id)->count(),
                'self' => Registration::query()->where('event_id', $event->id)->where('consent_basis', 'self')->count(),
            ],
            'audience' => $event->setting('audience', 'school'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $event = Event::current();
        $data = $request->validate([
            'school' => ['required', 'boolean'],
            'self' => ['required', 'boolean'],
            'age_of_majority' => ['required', 'integer', 'between:16,21'],
            'wording' => ['present', 'array:'.implode(',', self::PATHS)],
            'wording.*' => ['nullable', 'string', 'max:'.self::MAX_WORDS],
        ], [
            'age_of_majority.*' => 'The age of majority is from 16 to 21.',
            'wording.*.max' => 'Keep your own words to '.self::MAX_WORDS.' characters.',
        ]);

        $base = $event->baseSettings()['consent'] ?? [];
        $want = [
            'school' => (bool) $data['school'],
            'self' => (bool) $data['self'],
            'age_of_majority' => (int) $data['age_of_majority'],
        ];
        $own = [];
        foreach ($want as $key => $value) {
            $default = $key === 'age_of_majority' ? (int) ($base[$key] ?? 18) : (bool) ($base[$key] ?? true);
            if ($value !== $default) {
                $own[$key] = $value;
            }
        }
        foreach (self::PATHS as $path) {
            $words = self::clean($data['wording'][$path] ?? '');
            if ($words !== self::clean($base['wording'][$path] ?? '')) {
                $own['wording'][$path] = $words;
            }
        }

        $overrides = $event->overrides ?? [];
        $before = $overrides['consent'] ?? [];
        unset($overrides['consent']);
        if ($own) {
            $overrides['consent'] = $own;
        }
        $event->applyOverrides($overrides);
        Event::forgetCurrent();
        $changed = array_keys(array_diff_key(Arr::dot($before) + Arr::dot($own), array_intersect_assoc(Arr::dot($before), Arr::dot($own))));
        Audit::record('event.consent', $event->slug, ['changed' => $changed]);

        return back()->with('success', $changed ? 'Consent saved.' : 'Nothing to save: consent is as it was.');
    }

    /** One block of the organisers' words: trimmed, with at most one empty line between paragraphs. */
    public static function clean(?string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", (string) $text);
        $text = preg_replace("/[ \t]+\n/", "\n", $text);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }
}
