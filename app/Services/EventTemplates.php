<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Organisation;

/**
 * What a new event starts from (ROADMAP-V5 B3, DECISIONS 125): a template, or a copy of one of the organisation's own
 * events. The config files stay the seed format: the GenAlpha pack (config/event.php) is the first template.
 */
final class EventTemplates
{
    /** @return array<string, array{label: string, description: string}> */
    public static function all(): array
    {
        return [
            'genalpha' => [
                'label' => 'GenAlpha: law and AI for teens',
                'description' => 'A three-hour challenge for 13 to 17 year olds: rate a law, write a rule, build a phone prototype, pitch to judges. Parent and school consent, mentors at every table.',
            ],
        ];
    }

    /** The settings a new event starts with, before its basics are applied. */
    public static function settings(string $template): array
    {
        return match ($template) {
            'genalpha' => config('event'),
        };
    }

    /** The organisation's events a new one can copy: everything but registrations, teams and results. */
    public static function copyable(Organisation $org): array
    {
        return $org->events()->orderByDesc('id')->get(['id', 'name', 'slug', 'settings'])
            ->map(fn (Event $e) => ['id' => $e->id, 'name' => $e->name, 'date' => $e->setting('date_label')])->all();
    }
}
