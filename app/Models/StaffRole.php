<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A staff login's role in an organisation, or in one of its events (ROADMAP-V5 B1, DECISIONS 120). Organisers and the
 * Safeguarding Lead hold theirs across the organisation (event_id null); judges and mentors hold theirs for one
 * event. A login with no row for an event is nobody there.
 */
class StaffRole extends Model
{
    /** Roles held across every event of the organisation; the rest are held per event. */
    public const ORGANISATION_WIDE = ['organiser', 'safeguarding_lead'];

    protected $fillable = ['user_id', 'organisation_id', 'event_id', 'role'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The rows that give a role in this event: its own, and its organisation's. */
    public function scopeFor(Builder $query, Event $event): Builder
    {
        return $query->where('organisation_id', $event->organisation_id)
            ->where(fn ($q) => $q->whereNull('event_id')->orWhere('event_id', $event->id));
    }
}
