<?php

namespace App\Services;

use App\Models\DeckAnswer;
use App\Models\Event;
use App\Models\Team;
use App\Support\WordFilter;
use Illuminate\Validation\ValidationException;

/**
 * A team's pitch deck: the stream's template (config/decks.php) filled with the team's answers.
 * The same data feeds the wizard, the slide renderer, present mode, judging and the PDF.
 */
class Deck
{
    public const ICON_FIELD = '_icon';

    public const MAX_CHARS = 600; // word limits are soft; this hard cap only stops abuse

    /** Prototype answers (kinds app and screen) are JSON, checked block by block. */
    public const JSON_KINDS = ['app', 'screen'];

    /**
     * The template for a stream, with clause choices filled in from the event. A stream is one of the event's
     * tracks (B3 stage 2): its deck gives the steps, and a track the organisers set gives its own label and question.
     */
    public static function template(string $stream): array
    {
        $event = Event::current();
        $track = $event->track($stream);
        $deck = $track['deck'] ?? $stream;
        if (! in_array($deck, Event::DECKS, true)) {
            $deck = in_array($event->setting('challenge'), Event::DECKS, true) ? $event->setting('challenge') : 'shape';
        }
        $tpl = [...config("decks.$deck"), 'steps' => $event->deckSteps($deck)]; // the event's own steps (DECISIONS 128)
        if ($track && $track['own']) {
            $tpl['label'] = $track['label'];
            $tpl['question'] = $track['question'] !== '' ? $track['question'] : ($tpl['question'] ?? null);
        }
        $clauses = $event->setting('clauses', []);
        foreach ($tpl['steps'] as &$step) {
            $step['example'] ??= null;
            $step['bonus'] ??= null;
            foreach ($step['fields'] as &$f) {
                $f['kind'] ??= 'text';
                $f['words'] ??= null;
                if ($f['kind'] === 'clause') {
                    $f['options'] = array_values($clauses);
                }
            }
        }

        return [...$tpl, 'stream' => $stream, 'prototype' => config('decks.prototype')];
    }

    public static function icons(): array
    {
        return config('decks.icons', []);
    }

    /** step => field => ['value', 'version', 'words'] */
    public static function answers(Team $team): array
    {
        $out = [];
        foreach ($team->deckAnswers()->get() as $a) {
            $out[$a->step][$a->field] = ['value' => $a->value, 'version' => $a->version, 'words' => self::words($a->value)];
        }

        return $out;
    }

    public static function words(?string $text): int
    {
        $text = trim((string) $text);

        return $text === '' ? 0 : count(preg_split('/\s+/u', $text));
    }

    /** True when every box on the step has an answer (optional boxes aside). */
    public static function stepDone(array $step, array $answers): bool
    {
        foreach ($step['fields'] as $f) {
            if (empty($f['optional']) && ! self::filled($f, $answers[$step['key']][$f['key']]['value'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /** An app counts once it has a name and a feature; a screen once it has a block. */
    public static function filled(array $field, ?string $value): bool
    {
        if (trim((string) $value) === '') {
            return false;
        }
        $kind = $field['kind'] ?? 'text';
        if (! in_array($kind, self::JSON_KINDS, true)) {
            return true;
        }
        $v = json_decode($value, true) ?: [];

        return $kind === 'app' ? ! empty($v['name']) && ! empty($v['feature']) : ! empty($v['blocks']);
    }

    /** The team's made-up user and design challenge, one per team number: the event's `personas`, else config/decks.php's. */
    public static function persona(Team $team): ?array
    {
        $all = self::personas($team->ownEvent() ?? Event::current());

        return $all ? $all[($team->number - 1) % count($all)] : null;
    }

    /** An event's personas: its own list where it has one (a template sets none, DECISIONS 130), else GenAlpha's. */
    public static function personas(Event $event): array
    {
        $own = $event->setting('personas');

        return is_array($own) ? array_values($own) : (array) config('decks.personas', []);
    }

    /** Everything a slide renderer needs: template, answers, team label and title. */
    public static function full(Team $team): array
    {
        $tpl = self::template($team->stream);
        $answers = self::answers($team);

        return [
            'team' => ['id' => $team->id, 'number' => $team->number, 'stream' => $team->stream, 'label' => $team->label(), 'persona' => self::persona($team)],
            'title' => $answers['team']['name']['value'] ?? null,
            'template' => $tpl,
            'answers' => (object) $answers,
            'done' => count(array_filter($tpl['steps'], fn ($s) => self::stepDone($s, $answers))),
            'steps' => count($tpl['steps']),
        ];
    }

    /** Finds a step and a field in the template, or fails validation. */
    public static function field(array $tpl, string $stepKey, string $fieldKey): array
    {
        $step = collect($tpl['steps'])->firstWhere('key', $stepKey);
        if (! $step) {
            throw ValidationException::withMessages(['step' => 'That step is not in your deck.']);
        }
        if ($fieldKey === self::ICON_FIELD) {
            return [$step, ['key' => self::ICON_FIELD, 'kind' => 'icon', 'options' => self::icons()]];
        }
        $field = collect($step['fields'])->firstWhere('key', $fieldKey);
        if (! $field) {
            throw ValidationException::withMessages(['field' => 'That box is not on this step.']);
        }

        return [$step, $field];
    }

    /** A value the team typed in place of the listed choices, where the field allows it. */
    public static function isCustom(array $field, ?string $value): bool
    {
        return $field['kind'] === 'choice' && ! empty($field['custom']) && $value !== null && ! in_array($value, $field['options'], true);
    }

    /** Checks a value against the field: fixed choices must be one of the options (or the team's own, where allowed). */
    public static function clean(array $field, ?string $value): ?string
    {
        $value = $value === null ? null : trim(preg_replace("/[ \t]+/", ' ', str_replace("\r", '', $value)));
        if ($value === '' || $value === null) {
            return null;
        }
        if (in_array($field['kind'], self::JSON_KINDS, true)) {
            return self::cleanPrototype($field['kind'], $value);
        }
        if ($field['kind'] === 'link') {
            // A link to the team's own work, such as a video or a shared document (DECISIONS 128): one web address.
            if (mb_strlen($value) > 500 || ! preg_match('~^https?://[^\s/$.?#][^\s]*$~iu', $value) || ! filter_var($value, FILTER_VALIDATE_URL)) {
                throw ValidationException::withMessages(['value' => 'Paste one web address, starting with https://.']);
            }

            return $value;
        }
        if (self::isCustom($field, $value)) {
            // A name the team made up (DECISIONS 107): short, one line, letters, numbers and simple punctuation.
            if (mb_strlen($value) > ($field['custom_chars'] ?? 30) || ! preg_match("/^[\\p{L}\\p{N} '&!.,-]+$/u", $value)) {
                throw ValidationException::withMessages(['value' => 'Keep your own name short: letters, numbers and spaces, up to '.($field['custom_chars'] ?? 30).' characters.']);
            }

            return $value;
        }
        if (in_array($field['kind'], ['choice', 'clause', 'icon'], true) && ! in_array($value, $field['options'], true)) {
            throw ValidationException::withMessages(['value' => 'Pick one of the choices.']);
        }
        if (mb_strlen($value) > self::MAX_CHARS) {
            throw ValidationException::withMessages(['value' => 'That is too long for a slide.']);
        }

        return $value;
    }

    /**
     * Saves one answer box. Returns null when saved, or the current answer when someone else saved since
     * `$version` (the caller shows both and lets the team pick).
     */
    public static function save(Team $team, string $stepKey, string $fieldKey, ?string $value, int $version, ?int $registrationId, ?int $userId): ?array
    {
        [, $field] = self::field(self::template($team->stream), $stepKey, $fieldKey);
        $value = self::clean($field, $value);

        $answer = DeckAnswer::query()->where('team_id', $team->id)->where('step', $stepKey)->where('field', $fieldKey)->lockForUpdate()->first();
        $current = $answer?->version ?? 0;
        if ($current !== $version) {
            return ['value' => $answer?->value, 'version' => $current];
        }
        $values = [
            'first_filled_at' => $answer?->first_filled_at ?? ($value !== null ? now() : null),
            'value' => $value,
            'version' => $current + 1,
            'registration_id' => $registrationId,
            'user_id' => $userId,
            'flags' => $value && (in_array($field['kind'], ['text', 'link', ...self::JSON_KINDS], true) || self::isCustom($field, $value)) ? (WordFilter::flags(self::plainText($field['kind'], $value)) ?: null) : null,
        ];
        $answer
            ? $answer->update($values)
            : DeckAnswer::create(['team_id' => $team->id, 'step' => $stepKey, 'field' => $fieldKey, ...$values]);
        if ($stepKey === 'line' && $fieldKey === 'line') {
            RoomVote::syncDeckLine($team, $value); // the declaration line goes to the organiser for approval
        }

        return null;
    }

    public static function stepUnlocked(Event $event, string $stepKey): bool
    {
        return RunOfShow::isUnlocked($event, $stepKey);
    }

    /** A prototype answer as one line of plain text, for CSV exports; other answers as they are. */
    public static function readable(array $field, ?string $value): string
    {
        $kind = $field['kind'] ?? 'text';
        if (! $value || ! in_array($kind, self::JSON_KINDS, true)) {
            return (string) $value;
        }
        $v = json_decode($value, true) ?: [];
        if ($kind === 'app') {
            return trim(($v['name'] ?? '').(isset($v['type']) ? " ({$v['type']})" : '').(isset($v['feature']) ? ", feature: {$v['feature']}" : ''));
        }
        $labels = config('decks.prototype.blocks');
        $parts = array_map(function ($b) use ($labels) {
            $words = array_filter([$b['from'] ?? null, $b['text'] ?? null, ...($b['options'] ?? []), ...($b['items'] ?? [])]);
            $to = isset($b['to']) ? " → screen {$b['to']}" : '';

            return '['.($labels[$b['type']] ?? $b['type']).$to.'] '.implode(' / ', $words);
        }, $v['blocks'] ?? []);

        return trim(($v['title'] ?? '').': '.implode('; ', $parts), ': ');
    }

    /** Every word a team typed into an answer, for the word filter. */
    public static function plainText(string $kind, string $value): string
    {
        if (! in_array($kind, self::JSON_KINDS, true)) {
            return $value;
        }
        $words = [];
        $decoded = json_decode($value, true) ?: [];
        array_walk_recursive($decoded, function ($v, $k) use (&$words) {
            if (is_string($v) && ! in_array($k, ['type', 'theme', 'logo', 'icon', 'style'], true)) {
                $words[] = $v;
            }
        });

        return implode("\n", $words);
    }

    /**
     * Checks a prototype answer and returns it in a fixed shape: known keys only, every choice from its list,
     * every text short. Anything else is refused, so a slide never meets a block it cannot draw.
     */
    public static function cleanPrototype(string $kind, string $json): ?string
    {
        if (strlen($json) > 6000 || ! is_array($v = json_decode($json, true))) {
            throw ValidationException::withMessages(['value' => 'That prototype could not be saved. Try again.']);
        }
        $cfg = config('decks.prototype');
        $text = fn ($x, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', is_string($x) ? $x : '')), 0, $max);
        $pick = fn ($x, array $list) => is_string($x) && in_array($x, $list, true) ? $x : null;

        if ($kind === 'app') {
            $out = array_filter([
                'name' => $text($v['name'] ?? '', 24),
                'feature' => $text($v['feature'] ?? '', 40),
                'type' => $pick($v['type'] ?? null, $cfg['types']),
                'theme' => $pick($v['theme'] ?? null, array_keys($cfg['themes'])),
                'logo' => $pick($v['logo'] ?? null, self::icons()),
            ], fn ($x) => $x !== null && $x !== '');

            return $out ? json_encode($out, JSON_UNESCAPED_UNICODE) : null;
        }

        $blocks = [];
        foreach (array_slice(is_array($v['blocks'] ?? null) ? $v['blocks'] : [], 0, $cfg['max_blocks']) as $b) {
            $type = is_array($b) ? ($b['type'] ?? null) : null;
            if (! isset($cfg['blocks'][$type])) {
                throw ValidationException::withMessages(['value' => 'That block is not in the builder.']);
            }
            $list = fn ($x, int $n) => array_values(array_filter(array_map(fn ($i) => $text($i, 40), array_slice(is_array($x) ? $x : [], 0, $n)), 'strlen'));
            $blocks[] = array_filter(match ($type) {
                'heading', 'text', 'alert' => ['text' => $text($b['text'] ?? '', $type === 'heading' ? 50 : 140)],
                'message' => ['from' => $text($b['from'] ?? '', 30), 'text' => $text($b['text'] ?? '', 140)],
                'toggle' => ['text' => $text($b['text'] ?? '', 60), 'on' => (bool) ($b['on'] ?? false)],
                'choice' => ['text' => $text($b['text'] ?? '', 80), 'options' => $list($b['options'] ?? [], 3)],
                'checklist' => ['items' => $list($b['items'] ?? [], 4)],
                'picture' => ['icon' => $pick($b['icon'] ?? null, self::icons()) ?? 'smartphone', 'text' => $text($b['text'] ?? '', 80)],
                'timer' => ['text' => $text($b['text'] ?? '', 40), 'minutes' => max(1, min(60, (int) ($b['minutes'] ?? 5)))],
                'button' => [
                    'text' => $text($b['text'] ?? '', 30),
                    'style' => ($b['style'] ?? '') === 'plain' ? 'plain' : 'main',
                    'to' => max(0, min($cfg['screens'], (int) ($b['to'] ?? 0))) ?: null,
                ],
            }, fn ($x) => $x !== null && $x !== '' && $x !== []) + ['type' => $type];
        }
        $title = $text($v['title'] ?? '', 30);
        if (! $blocks && $title === '') {
            return null;
        }

        return json_encode(array_filter(['title' => $title, 'blocks' => $blocks], fn ($x) => $x !== '' && $x !== []), JSON_UNESCAPED_UNICODE);
    }
}
