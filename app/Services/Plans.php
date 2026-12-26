<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Organisation;
use App\Models\Registration;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * What an organisation's plan lets it do (ROADMAP-V5 Part C, DECISIONS 131). Plans and their limits are in
 * config/hatua.php. A paid plan whose paid time ran out keeps working for `grace_days`, then the organisation is held
 * to Starter's limits until it pays again. Nothing it made is taken away: a limit only stops the next step (publishing
 * another event, another participant, a branding change).
 */
final class Plans
{
    public const FREE = 'starter';

    /** @return array<string, array> every plan, by id */
    public static function all(): array
    {
        return collect(config('hatua.plans', []))->keyBy('id')->all();
    }

    /**
     * The plan as it applies today: its id, name and limits, and whether a paid plan has lapsed.
     *
     * @return array{id: string, name: string, limits: array, lapsed: bool, chosen: string, paid_until: ?Carbon, period: ?string}
     */
    public static function of(Organisation $org): array
    {
        Billing::advance($org); // paid time that waited for this plan to end
        $all = self::all();
        $chosen = isset($all[$org->plan]) ? $org->plan : self::FREE;
        $lapsed = $org->plan_paid_until !== null
            && $org->plan_paid_until->copy()->addDays((int) config('hatua.grace_days', 7))->isPast();
        $plan = $all[$lapsed ? self::FREE : $chosen];

        return [
            'id' => $plan['id'],
            'name' => $plan['name'],
            'limits' => $plan['limits'] ?? [],
            'lapsed' => $lapsed,
            'chosen' => $chosen,
            'paid_until' => $org->plan_paid_until,
            'period' => $org->plan_period,
        ];
    }

    public static function limit(Organisation $org, string $key): mixed
    {
        return self::of($org)['limits'][$key] ?? null;
    }

    public static function allows(Organisation $org, string $feature): bool
    {
        return (bool) self::limit($org, $feature);
    }

    private const FEATURES = [
        'branding' => 'Your own logo, colours and emails come',
        'domain' => 'Your own web address comes',
        'kiosks' => 'Walk-in kiosks come',
    ];

    /** Why the plan does not have this feature, naming the smallest plan that does; null when it has it. */
    public static function refusal(Organisation $org, string $feature): ?string
    {
        if (self::allows($org, $feature)) {
            return null;
        }
        $with = collect(self::all())->first(fn ($p) => ! empty($p['limits'][$feature]));

        return self::FEATURES[$feature].' with the '.($with['name'] ?? 'a bigger').' plan. See Billing.';
    }

    /** The most participants an event of this organisation may have, or null for no limit. */
    public static function participants(Organisation $org): ?int
    {
        $n = self::limit($org, 'participants');

        return $n === null ? null : (int) $n;
    }

    /** Published events of the organisation that are not over yet (dated today or later). */
    public static function liveEvents(Organisation $org, ?Event $except = null): int
    {
        return $org->events()->where('status', Event::PUBLISHED)
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->get()->filter(fn (Event $e) => ($e->setting('date') ?? '9999-12-31') >= now()->toDateString())->count();
    }

    /** Published events of the organisation dated in this calendar year. */
    public static function eventsInYear(Organisation $org, int $year, ?Event $except = null): int
    {
        return $org->events()->where('status', Event::PUBLISHED)
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->get()->filter(fn (Event $e) => (int) substr((string) $e->setting('date'), 0, 4) === $year)->count();
    }

    /** Why this event cannot be published on the plan, or null when it can. */
    public static function publishBlock(Event $event): ?string
    {
        $org = $event->organisation;
        $plan = self::of($org);
        $live = $plan['limits']['live_events'] ?? null;
        if ($live !== null && self::liveEvents($org, $event) >= $live) {
            return "The {$plan['name']} plan has {$live} live ".($live === 1 ? 'event' : 'events').' at a time: unpublish one that is still to come, or choose a bigger plan on Billing.';
        }
        $year = (int) substr((string) $event->setting('date'), 0, 4);
        $perYear = $plan['limits']['events_per_year'] ?? null;
        if ($perYear !== null && self::eventsInYear($org, $year, $event) >= $perYear) {
            return "The {$plan['name']} plan has {$perYear} events a year, and {$year} has them all: choose a bigger plan on Billing.";
        }
        $cap = self::participants($org);
        if ($cap !== null && (int) $event->setting('capacity.teens', 0) > $cap) {
            return "The {$plan['name']} plan has up to {$cap} participants an event: lower this event's number on Event basics, or choose a bigger plan on Billing.";
        }

        return null;
    }

    /** A message for a form field that asks for more participants than the plan has, or null. */
    public static function participantsMessage(Organisation $org): string
    {
        $plan = self::of($org);

        return "The {$plan['name']} plan has up to ".self::participants($org).' participants an event. Choose a bigger plan on Billing for more.';
    }

    /**
     * Stops a participant registration past the plan's limit (DECISIONS 131). Called as each participant is saved, so
     * every way in (the form, a family, a school list, the kiosk, the desk) is held to it.
     */
    public static function guardRegistration(Registration $registration): void
    {
        if ($registration->role !== 'teen' || $registration->status === 'withdrawn') {
            return;
        }
        $event = Event::inHand($registration->event_id) ?? Event::find($registration->event_id);
        $cap = $event?->organisation ? self::participants($event->organisation) : null;
        if ($cap === null) {
            return;
        }
        $taken = Registration::withoutGlobalScopes()->where('event_id', $event->id)->where('role', 'teen')
            ->where('status', '!=', 'withdrawn')->count();
        if ($taken >= $cap) {
            throw ValidationException::withMessages([
                'capacity' => 'This event is full: it has room for '.$cap.' participants. Ask the organisers about a waiting list.',
            ]);
        }
    }
}
