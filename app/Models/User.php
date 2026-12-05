<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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
    ];

    public const ROLES = [
        'organiser' => 'Organiser',
        'safeguarding_lead' => 'Safeguarding Lead',
        'judge' => 'Judge',
        'mentor' => 'Mentor',
    ];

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
        return match ($this->role) {
            'judge' => 'judge.index',
            'mentor' => 'mentor.index',
            default => 'admin.overview',
        };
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
        ];
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /** Organisers and the Safeguarding Lead must use two-step sign-in (roadmap v3, J3). */
    public function needsTwoFactor(): bool
    {
        return $this->isOrganiser() && (bool) config('genalpha.require_two_factor');
    }
}
