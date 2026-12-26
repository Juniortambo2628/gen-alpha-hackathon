<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEvent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Registration extends Model
{
    use BelongsToEvent;

    public const ROLES = [
        'teen' => 'A teen (13 to 17)',
        'mentor' => 'Mentor or technologist',
        'child_officer_lawyer' => 'Children officer or lawyer',
        'judge' => 'Judge',
    ];

    public const ADULT_ROLES = ['mentor', 'child_officer_lawyer', 'judge'];

    public const TEAM_ADULT_ROLES = ['mentor', 'child_officer_lawyer'];

    public const STATUSES = ['pending_consent', 'confirmed', 'checked_in', 'withdrawn'];

    /** How a participant was consented (DECISIONS 109). */
    public const CONSENT_BASES = [
        'guardian' => 'Parent or guardian (link)',
        'paper' => 'Signed paper form',
        'school' => 'School representative',
        'self' => 'Self (adult)',
        'partner' => 'Partner (Lawyers Hub)',
    ];

    /** The age track of an adult participant who consented for themselves (DECISIONS 109). */
    public const ADULT_TRACK = '18+';

    /** The tracks that take part in the hackathon draw: 13-17, adults, and teens with no track. */
    public const HACKATHON_TRACKS = [null, '13-17', self::ADULT_TRACK];

    public const PREFIX = ['teen' => 'T', 'mentor' => 'M', 'child_officer_lawyer' => 'C', 'judge' => 'J'];

    protected static function booted(): void
    {
        // Each new participant counts against the organisation's plan (DECISIONS 131), whichever way they came in.
        static::creating(fn (Registration $r) => \App\Services\Plans::guardRegistration($r));
    }

    protected $fillable = [
        'event_id', 'role', 'status', 'code', 'qr_token', 'first_name', 'age', 'county', 'joining_mode', 'kca_rep',
        'access_needs', 'full_name', 'organisation', 'email', 'phone', 'briefing_ack', 'conduct_ack', 'cleared',
        'team_id', 'checked_in_at', 'household_id', 'age_track', 'child_name', 'consent_basis', 'consent_grant_id', 'consent_ref', 'no_photos', 'consent_wording',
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
        'no_photos' => 'boolean',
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

    /**
     * The group this person came with (ROADMAP-V5 A5): a family form (H) or a school's consent (S), or null.
     * The draw can keep a group together, or make each group a team.
     */
    public function groupKey(): ?string
    {
        return $this->household_id ? 'H'.$this->household_id : ($this->consent_grant_id ? 'S'.$this->consent_grant_id : null);
    }

    public function consentGrant(): BelongsTo
    {
        return $this->belongsTo(ConsentGrant::class);
    }

    /** In the hackathon draw: the 13-17 track, adult participants, or a teen with no track. */
    public function inHackathon(): bool
    {
        return in_array($this->age_track, self::HACKATHON_TRACKS, true);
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
     * A school representative's consent reads "school", an adult's own "self" (DECISIONS 109).
     */
    public function consentStatus(): ?string
    {
        if (! $this->isTeen()) {
            return null;
        }
        if ($this->guardian) {
            return $this->guardian->consent_status;
        }

        return match ($this->consent_basis) {
            'school' => 'school',
            'self' => 'self',
            'paper' => 'paper',
            'guardian' => null, // the parent's details, and their answer with them, have been deleted
            default => 'lawyers_hub',
        };
    }

    /** No photos: the guardian's choice, or the school's or the adult's own (DECISIONS 109). */
    public function noPhotos(): bool
    {
        return $this->no_photos || $this->guardian?->photo_preference === 'no_photos';
    }

    public function isConfirmed(): bool
    {
        return in_array($this->status, ['confirmed', 'checked_in'], true);
    }

    public static function nextCode(int $eventId, string $role): string
    {
        $prefix = self::PREFIX[$role];
        $last = static::anyEvent()->where('event_id', $eventId)->where('code', 'like', $prefix.'-%')
            ->orderByDesc('id')->value('code');
        $n = $last ? ((int) substr($last, 2)) + 1 : 1;

        do {
            $code = sprintf('%s-%04d', $prefix, $n++);
        } while (static::anyEvent()->where('code', $code)->exists()); // codes are unique across the install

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
            'teen' => $this->age_track === self::ADULT_TRACK ? 'Participant (18 or over)' : ($this->age_track && $this->age_track !== '13-17' ? 'Child, ages '.str_replace('-', ' to ', $this->age_track) : 'Teen'),
            'mentor' => 'Mentor or technologist',
            'child_officer_lawyer' => 'Children officer or lawyer',
            'judge' => 'Judge',
            default => $this->role,
        };
    }
}
