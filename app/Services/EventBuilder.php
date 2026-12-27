<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Organisation;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * Makes and edits an event's basics (ROADMAP-V5 B3 step 1, DECISIONS 125): name, link, date and times, venue or
 * online, audience, capacity and contact. The basics go into the event's base, so later Event settings changes keep
 * them, and a new event is a draft until it is published.
 */
final class EventBuilder
{
    public const AUDIENCES = [
        'school' => 'School students (under 18)',
        'university' => 'University students',
        'open' => 'Open to adults',
    ];

    /** The settings that are dates (Y-m-d): moved with the event's date, so a copy keeps their spacing. */
    private const DATES = ['date', 'day0_briefing_date', 'feedback_date', 'data_deletion_date', 'registration_closes'];

    /** Times that are set from the start time, keeping their gap before it. */
    private const BEFORE_START = ['check_in_time', 'doors_open_time'];

    public static function create(Organisation $org, array $basics, array $from): Event
    {
        $settings = self::withBasics($from, $basics);
        $event = Event::create([
            'organisation_id' => $org->id,
            'slug' => $basics['slug'],
            'name' => $basics['name'],
            'status' => Event::DRAFT,
            'base' => $settings,
            'settings' => $settings,
        ]);

        return $event;
    }

    /** New basics for an existing event: on its base, then its Event settings changes on top again. */
    public static function update(Event $event, array $basics): void
    {
        $event->base = self::withBasics($event->baseSettings(), $basics);
        $event->name = $basics['name'];
        $event->settings = Event::mergeSettings($event->base, $event->overrides);
        $event->save();
    }

    /** The basics as the form shows them. */
    public static function basics(Event $event): array
    {
        return [
            'name' => $event->name,
            'slug' => $event->slug,
            'date' => $event->setting('date'),
            'start_time' => $event->setting('start_time'),
            'end_time' => $event->setting('end_time'),
            'online' => (bool) $event->setting('online', false),
            'venue' => $event->setting('online') ? '' : (string) $event->setting('venue', ''),
            'part_of' => $event->setting('festival') === $event->name ? '' : (string) $event->setting('festival', ''),
            'audience' => $event->setting('audience', 'school'),
            'age_min' => $event->ages()[0],
            'age_max' => $event->ages()[1],
            'participants' => (int) $event->setting('capacity.teens'),
            'teams' => (int) $event->setting('capacity.teams'),
            'contact_email' => (string) $event->setting('contact_email', ''),
            'contact_phone' => (string) $event->setting('contact_phone', ''),
        ];
    }

    private static function withBasics(array $settings, array $b): array
    {
        $old = isset($settings['date']) ? Carbon::parse($settings['date']) : null;
        $new = Carbon::parse($b['date']);
        if ($old) {
            $days = (int) $old->diffInDays($new, false);
            foreach (self::DATES as $key) {
                if (! empty($settings[$key])) {
                    $settings[$key] = Carbon::parse($settings[$key])->addDays($days)->toDateString();
                }
            }
            if (! empty($settings['day0_briefing_label']) && ! empty($settings['day0_briefing_date'])) {
                // "9 December, online": the new date, and whatever followed the old one.
                $rest = str_contains($settings['day0_briefing_label'], ',') ? substr($settings['day0_briefing_label'], strpos($settings['day0_briefing_label'], ',')) : '';
                $settings['day0_briefing_label'] = Carbon::parse($settings['day0_briefing_date'])->format('j F').$rest;
            }
        }
        $settings['date'] = $new->toDateString();
        $settings['date_label'] = $new->format('l j F Y');

        $oldStart = isset($settings['start_time']) ? Carbon::createFromFormat('H:i', $settings['start_time']) : null;
        foreach (self::BEFORE_START as $key) {
            if ($oldStart && ! empty($settings[$key])) {
                $before = (int) Carbon::createFromFormat('H:i', $settings[$key])->diffInMinutes($oldStart, false);
                $settings[$key] = Carbon::createFromFormat('H:i', $b['start_time'])->subMinutes(max(0, $before))->format('H:i');
            }
        }
        $settings['start_time'] = $b['start_time'];
        $settings['end_time'] = $b['end_time'];

        $settings['slug'] = $b['slug'];
        $settings['name'] = $b['name'];
        // "Part of" a bigger event (the festival); on its own, the event's name stands in for it.
        $partOf = trim((string) ($b['part_of'] ?? ''));
        $wasPartOf = $settings['festival'] ?? '';
        $settings['festival'] = $partOf !== '' ? $partOf : $b['name'];
        // The longer line goes with the festival it was written for: a template's own is not this event's.
        if ($partOf === '' || $partOf !== $wasPartOf || ($settings['festival_long'] ?? '') === '') {
            $settings['festival_long'] = $settings['festival'];
        }
        $settings['online'] = (bool) ($b['online'] ?? false);
        $settings['venue'] = $settings['online'] ? 'Online' : trim((string) $b['venue']);
        // The hall is the venue's first part ("Main hall, Sample Academy, Nakuru": Main hall), as the copy names it.
        $settings['hall'] = $settings['online'] ? 'Online' : trim(explode(',', $settings['venue'])[0]);
        $settings['audience'] = $b['audience'];
        if (isset($b['age_min'], $b['age_max'])) {
            $oldest = (int) Arr::get($settings, 'consent.age_of_majority', 18) - 1;
            $min = (int) $b['age_min'];
            $settings['ages'] = [
                'min' => $min,
                'max' => (int) $b['age_max'] >= $oldest ? null : (int) $b['age_max'], // empty: up to adulthood, whenever that is
                // Younger children stay welcome only where they already are, and only while they are younger.
                'family_min' => ($young = isset($settings['ages']) ? ($settings['ages']['family_min'] ?? null) : 5) && $young < $min ? $young : null,
            ];
        }
        Arr::set($settings, 'capacity.teens', (int) $b['participants']);
        Arr::set($settings, 'capacity.teams', (int) $b['teams']);
        $settings['contact_email'] = strtolower(trim($b['contact_email']));
        $settings['contact_phone'] = trim((string) ($b['contact_phone'] ?? ''));

        return $settings;
    }
}
