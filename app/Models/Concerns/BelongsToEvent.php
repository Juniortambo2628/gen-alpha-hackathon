<?php

namespace App\Models\Concerns;

use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record of one event (ROADMAP-V5 B1, DECISIONS 119). Every query sees only the current event's records, and a new
 * record joins the current event unless it names one. This is what keeps one organisation's data out of another's:
 * a link or a form for another event's record finds nothing.
 *
 * `anyEvent()` lifts it, for the few lookups that must look everywhere: a pass, a consent link, a kiosk start link
 * (each then opens its own event), and code numbers, which are unique across the install.
 */
trait BelongsToEvent
{
    public static function bootBelongsToEvent(): void
    {
        static::addGlobalScope('event', function (Builder $query) {
            $query->where($query->qualifyColumn('event_id'), Event::current()->id);
        });
        static::creating(function ($model) {
            $model->event_id ??= Event::current()->id;
        });
    }

    public static function anyEvent(): Builder
    {
        return static::withoutGlobalScope('event');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
