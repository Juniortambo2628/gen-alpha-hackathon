<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Event;

/**
 * Records a staff action (roadmap v3, J1). Callers pass a code or a team number as the subject,
 * never a name; meta keeps only short scalar values, so free text cannot slip in by accident.
 */
class Audit
{
    public static function record(string $action, ?string $subject = null, array $meta = []): void
    {
        $meta = collect($meta)
            ->filter(fn ($v) => is_scalar($v) || $v === null || (is_array($v) && collect($v)->every(fn ($x) => is_scalar($x))))
            ->map(fn ($v) => is_string($v) ? mb_substr($v, 0, 60) : (is_array($v) ? array_slice(array_values($v), 0, 20) : $v))
            ->all();

        AuditLog::create([
            'event_id' => rescue(fn () => Event::current()->id, null, false), // none on a site with no event yet
            'user_id' => auth()->id(),
            'action' => $action,
            'subject' => $subject !== null ? mb_substr($subject, 0, 40) : null,
            'meta' => $meta ?: null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
