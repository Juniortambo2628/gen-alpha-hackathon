<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Organisation;

/**
 * What a new event starts from (ROADMAP-V5 B3, DECISIONS 125): a template, or a copy of one of the organisation's own
 * events. The config files stay the seed format: the GenAlpha pack (config/event.php) is the first template, and
 * config/templates.php holds the others, each a set of settings on top of it.
 */
final class EventTemplates
{
    /**
     * GenAlpha's pack, then config/templates.php (DECISIONS 130). Each says what it is for, and the audience and
     * venue the new-event form starts from.
     *
     * @return array<string, array{label: string, description: string, audience: string, online: bool}>
     */
    public static function all(): array
    {
        $out = [
            'genalpha' => [
                'label' => 'GenAlpha: law and AI for teens',
                'description' => 'A three-hour challenge for 13 to 17 year olds: rate a law, write a rule, build a phone prototype, pitch to judges. Parent and school consent, mentors at every table.',
                'audience' => 'school',
                'online' => false,
                'ages' => self::ages(config('event')),
            ],
        ];
        foreach (config('templates', []) as $key => $t) {
            $out[$key] = [
                'label' => $t['label'],
                'description' => $t['description'],
                'audience' => $t['settings']['audience'] ?? 'school',
                'online' => (bool) ($t['settings']['online'] ?? false),
                'ages' => self::ages(self::settings($key)),
            ];
        }

        return $out;
    }

    /** The ages on its teams, as the new-event form shows them. */
    private static function ages(array $settings): array
    {
        return (new Event(['settings' => $settings]))->ages();
    }

    /** The settings a new event starts with, before its basics are applied: config/event.php, with the template's on top. */
    public static function settings(string $template): array
    {
        if ($template === 'genalpha') {
            return config('event');
        }

        return Event::mergeSettings(config('event'), config("templates.$template.settings"));
    }

    /** The organisation's events a new one can copy: everything but registrations, teams and results. */
    public static function copyable(Organisation $org): array
    {
        return $org->events()->orderByDesc('id')->get(['id', 'name', 'slug', 'settings'])
            ->map(fn (Event $e) => ['id' => $e->id, 'name' => $e->name, 'date' => $e->setting('date_label'), 'ages' => $e->ages()])->all();
    }
}
