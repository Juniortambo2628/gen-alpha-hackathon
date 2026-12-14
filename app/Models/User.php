<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laragear\WebAuthn\Contracts\WebAuthnAuthenticatable;
use Laragear\WebAuthn\WebAuthnAuthentication;

class User extends Authenticatable implements MustVerifyEmail, WebAuthnAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, WebAuthnAuthentication;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'team_id',
        'judge_lens',
    ];

    public const ROLES = [
        'organiser' => 'Organiser',
        'safeguarding_lead' => 'Safeguarding Lead',
        'judge' => 'Judge',
        'mentor' => 'Mentor',
    ];

    /** A passkey that is switched on (roadmap v3, J4). */
    public function hasPasskey(): bool
    {
        return $this->webAuthnCredentials()->whereNull('disabled_at')->exists();
    }

    /** Switched off from the Staff accounts page (DECISIONS 89): cannot sign in by any route. */
    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    public function isOrganiser(): bool
    {
        // The Safeguarding Lead can do everything an organiser can, plus see names.
        return in_array($this->role, ['organiser', 'safeguarding_lead'], true);
    }

    public function canSeeNames(): bool
    {
        return $this->role === 'safeguarding_lead';
    }

    public function homeRoute(): string
    {
        // Every staff login lands on My day (roadmap v4); its tasks link on to the role's screens.
        return 'my-day';
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'disabled_at' => 'datetime',
            'onboarded_at' => 'datetime',
        ];
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /** A code by email is a second step for this login (DECISIONS 110): two-step is required, and the email is confirmed. */
    public function canUseEmailCode(): bool
    {
        return $this->needsTwoFactor() && $this->hasVerifiedEmail() && (bool) config('genalpha.two_factor_email');
    }

    /**
     * The second steps this login can use at sign-in, in the order the challenge offers them (DECISIONS 110).
     *
     * @return list<string> app | email | passkey
     */
    public function secondSteps(): array
    {
        return array_values(array_filter([
            $this->hasTwoFactor() ? 'app' : null,
            $this->canUseEmailCode() ? 'email' : null,
            $this->needsTwoFactor() && $this->hasPasskey() ? 'passkey' : null,
        ]));
    }

    /** Every staff login must use two-step sign-in (roadmap v3, J3): organisers, the Safeguarding Lead, judges and mentors. */
    public function needsTwoFactor(): bool
    {
        return array_key_exists($this->role, self::ROLES) && (bool) config('genalpha.require_two_factor');
    }
}
