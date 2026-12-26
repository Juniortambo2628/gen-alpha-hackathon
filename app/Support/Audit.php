<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Organisation;

/**
 * Records a staff action (roadmap v3, J1). Callers pass a code or a team number as the subject,
 * never a name; meta keeps only short scalar values, so free text cannot slip in by accident.
 */
class Audit
{
    public static function record(string $action, ?string $subject = null, array $meta = [], ?Event $event = null): void
    {
        $meta = collect($meta)
            ->filter(fn ($v) => is_scalar($v) || $v === null || (is_array($v) && collect($v)->every(fn ($x) => is_scalar($x))))
            ->map(fn ($v) => is_string($v) ? mb_substr($v, 0, 60) : (is_array($v) ? array_slice(array_values($v), 0, 20) : $v))
            ->all();

        AuditLog::create([
            // The event it is about, when that is not the one open: a payment Paystack tells us of, a command.
            'event_id' => $event?->id ?? rescue(fn () => Event::current()->id, null, false), // none on a site with no event yet
            'user_id' => auth()->id(),
            'action' => $action,
            'subject' => $subject !== null ? mb_substr($subject, 0, 40) : null,
            'meta' => $meta ?: null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    /** An entry about an organisation: in its own log, whichever event is open (DECISIONS 134). */
    public static function forOrganisation(Organisation $org, string $action, array $meta = []): void
    {
        $event = $org->homeEvent();
        if (! $event) {
            return; // no event, no log to keep it in
        }
        self::record($action, $org->slug, $meta, $event);
    }
}
