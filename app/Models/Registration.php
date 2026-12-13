<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Registration extends Model
{
    public const ROLES = [
        'teen' => 'A teen (13 to 17)',
        'mentor' => 'Mentor or technologist',
        'child_officer_lawyer' => 'Children officer or lawyer',
        'judge' => 'Judge',
    ];

    public const ADULT_ROLES = ['mentor', 'child_officer_lawyer', 'judge'];

    public const TEAM_ADULT_ROLES = ['mentor', 'child_officer_lawyer'];

    public const STATUSES = ['pending_consent', 'confirmed', 'checked_in', 'withdrawn'];

    public const PREFIX = ['teen' => 'T', 'mentor' => 'M', 'child_officer_lawyer' => 'C', 'judge' => 'J'];

    protected $fillable = [
        'event_id', 'role', 'status', 'code', 'qr_token', 'first_name', 'age', 'county', 'joining_mode', 'kca_rep',
        'access_needs', 'full_name', 'organisation', 'email', 'phone', 'briefing_ack', 'conduct_ack', 'cleared',
        'team_id', 'checked_in_at', 'household_id', 'age_track', 'child_name',
    ];

    /** Names never leave the model by accident (toArray / JSON). */
    protected $hidden = ['first_name', 'child_name', 'access_needs', 'qr_token'];

    protected $casts = [
        'first_name' => 'encrypted',
        'child_name' => 'encrypted',
        'access_needs' => 'encrypted',
        'kca_rep' => 'boolean',
        'briefing_ack' => 'boolean',
        'conduct_ack' => 'boolean',
        'cleared' => 'boolean',
        'checked_in_at' => 'datetime',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function guardian(): HasOne
    {
        return $this->hasOne(Guardian::class);
    }

    public function isTeen(): bool
    {
        return $this->role === 'teen';
    }

    /**
     * given, pending or declined from the parent's form on this site. A teen with no parent contact here was added
     * at the desk (DECISIONS 96): Lawyers Hub holds that consent, so they read "lawyers_hub", never "pending".
     */
    public function consentStatus(): ?string
    {
        if (! $this->isTeen()) {
            return null;
        }

        return $this->guardian ? $this->guardian->consent_status : 'lawyers_hub';
    }

    public function isConfirmed(): bool
    {
        return in_array($this->status, ['confirmed', 'checked_in'], true);
    }

    public static function nextCode(int $eventId, string $role): string
    {
        $prefix = self::PREFIX[$role];
        $last = static::query()->where('event_id', $eventId)->where('code', 'like', $prefix.'-%')
            ->orderByDesc('id')->value('code');
        $n = $last ? ((int) substr($last, 2)) + 1 : 1;

        do {
            $code = sprintf('%s-%04d', $prefix, $n++);
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }

    public function issuePass(): void
    {
        if (! $this->qr_token) {
            $this->qr_token = Str::random(40);
        }
    }

    public function joiningLabel(): ?string
    {
        return match ($this->joining_mode) {
            'in_person' => 'In person',
            'county_site' => 'County site',
            default => null,
        };
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            'teen' => $this->age_track && $this->age_track !== '13-17' ? 'Child, ages '.str_replace('-', ' to ', $this->age_track) : 'Teen',
            'mentor' => 'Mentor or technologist',
            'child_officer_lawyer' => 'Children officer or lawyer',
            'judge' => 'Judge',
            default => $this->role,
        };
    }
}
