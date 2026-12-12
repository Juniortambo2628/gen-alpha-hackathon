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

    /** The template for a stream, with clause choices filled in from the event. */
    public static function template(string $stream): array
    {
        $tpl = config("decks.$stream") ?? config('decks.'.config('event.challenge', 'shape'));
        $clauses = Event::current()->setting('clauses', []);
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

        return [...$tpl, 'stream' => $stream];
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

    /** True when every box on the step has an answer. */
    public static function stepDone(array $step, array $answers): bool
    {
        foreach ($step['fields'] as $f) {
            if (trim((string) ($answers[$step['key']][$f['key']]['value'] ?? '')) === '') {
                return false;
            }
        }

        return true;
    }

    /** Everything a slide renderer needs: template, answers, team label and title. */
    public static function full(Team $team): array
    {
        $tpl = self::template($team->stream);
        $answers = self::answers($team);

        return [
            'team' => ['id' => $team->id, 'number' => $team->number, 'stream' => $team->stream, 'label' => $team->label()],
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

    /** Checks a value against the field: fixed choices must be one of the options. */
    public static function clean(array $field, ?string $value): ?string
    {
        $value = $value === null ? null : trim(preg_replace("/[ \t]+/", ' ', str_replace("\r", '', $value)));
        if ($value === '' || $value === null) {
            return null;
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
            'flags' => $field['kind'] === 'text' && $value ? (WordFilter::flags($value) ?: null) : null,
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
}
