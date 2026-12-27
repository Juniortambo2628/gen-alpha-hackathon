<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;

class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable;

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

    /** Marks "no role given" apart from a role taken away (null). */
    private const UNSET = "\0unset";

    /** A role given through fill, create or update, written to staff_roles once the login is saved. */
    private ?string $pendingRole = self::UNSET;

    /** @var array<int, ?string> the role in each event, by event id, as read this request */
    private array $roleIn = [];

    private ?string $siteRole = null;

    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if ($user->pendingRole !== self::UNSET) {
                $role = $user->pendingRole;
                $user->pendingRole = self::UNSET;
                $user->giveRole($role, Event::current());
            }
        });
    }

    public function staffRoles(): HasMany
    {
        return $this->hasMany(StaffRole::class);
    }

    /**
     * The login's role in the event this request is about (DECISIONS 120): the organisation's role if it holds one,
     * else the event's own, else null (nobody here).
     */
    public function getRoleAttribute(): ?string
    {
        if ($this->pendingRole !== self::UNSET) {
            return $this->pendingRole;
        }

        return $this->roleIn(Event::current());
    }

    /** `role` is not a column: setting it gives the role in the current event once the login is saved. */
    public function setRoleAttribute(?string $role): void
    {
        $this->pendingRole = $role;
    }

    public function roleIn(Event $event): ?string
    {
        if (! $this->exists) {
            return null;
        }
        if (! array_key_exists($event->id, $this->roleIn)) {
            $this->roleIn[$event->id] = $this->staffRoles()->for($event)->orderByRaw('event_id is not null')->value('role');
        }

        return $this->roleIn[$event->id];
    }

    /**
     * Gives this login a role in the event, or takes its role there away (null). Organisers and the Safeguarding Lead
     * get theirs across the event's organisation, replacing any per-event role there; a judge or mentor role is for
     * this event only, and replaces an organisation-wide one (DECISIONS 120).
     */
    public function giveRole(?string $role, Event $event): void
    {
        DB::transaction(function () use ($role, $event) {
            $org = $event->organisation_id;
            $wide = in_array($role, StaffRole::ORGANISATION_WIDE, true);
            $this->staffRoles()->where('organisation_id', $org)
                ->when(! $wide, fn ($q) => $q->where(fn ($w) => $w->whereNull('event_id')->orWhere('event_id', $event->id)))
                ->delete();
            if ($role !== null) {
                $this->staffRoles()->create(['organisation_id' => $org, 'event_id' => $wide ? null : $event->id, 'role' => $role]);
            }
        });
        $this->roleIn = [];
        $this->siteRole = null;
    }

    /** Logins with one of these roles in the event (the current one unless given). */
    public function scopeWithRole(Builder $query, string|array $roles, ?Event $event = null): Builder
    {
        $event ??= Event::current();
        $roles = (array) $roles;

        // The organisation's role wins over an event's own (see roleIn), so an event row only counts without one.
        return $query->where(fn ($q) => $q
            ->whereIn('id', StaffRole::query()->select('user_id')->where('organisation_id', $event->organisation_id)->whereNull('event_id')->whereIn('role', $roles))
            ->orWhere(fn ($e) => $e
                ->whereIn('id', StaffRole::query()->select('user_id')->where('event_id', $event->id)->whereIn('role', $roles))
                ->whereNotIn('id', StaffRole::query()->select('user_id')->where('organisation_id', $event->organisation_id)->whereNull('event_id'))));
    }

    /** Logins with any staff role in the event. */
    public function scopeStaffHere(Builder $query, ?Event $event = null): Builder
    {
        return $query->withRole(array_keys(self::ROLES), $event);
    }

    /** Whether the login has any role in the event's organisation: then its staff know it already. */
    public function hasRoleInOrganisation(Event $event): bool
    {
        return $this->staffRoles()->where('organisation_id', $event->organisation_id)->exists();
    }

    /**
     * The login's role in the organisation that runs this site (DECISIONS 134): backups and System health cover every
     * organisation on it, so they open only to its organisers, whichever event is open. No customer holds one.
     */
    private function siteRole(): ?string
    {
        return $this->siteRole ??= $this->staffRoles()->whereNull('event_id')->whereIn('role', StaffRole::ORGANISATION_WIDE)
            ->whereIn('organisation_id', Organisation::query()->select('id')->where('slug', config('hatua.organisation.slug')))->value('role');
    }

    public function runsSite(): bool
    {
        return $this->siteRole() !== null;
    }

    /** Backups hold every organisation's names, so only the site's own Safeguarding Lead downloads them. */
    public function mayDownloadBackups(): bool
    {
        return $this->siteRole() === 'safeguarding_lead';
    }

    /** Whether the login also holds a role in another organisation: then only Hatua manages the login itself. */
    public function hasRoleElsewhere(?Event $event = null): bool
    {
        $event ??= Event::current();

        return $this->staffRoles()->where('organisation_id', '!=', $event->organisation_id)->exists();
    }

    /** Signs in with a fingerprint, face or PIN (roadmap v3, J4). */
    public function hasPasskey(): bool
    {
        return $this->hasPasskeysEnabled();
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

    /**
     * The owner of the address has shown it is theirs from outside this login: with Google, or a link sent to them.
     * Until then anybody could have made the login, so what was set up before stops working: the password, second
     * steps, passkeys and signed-in devices (DECISIONS 141). A confirmed login is left as it is.
     */
    public function claim(): bool
    {
        if ($this->hasVerifiedEmail()) {
            return false;
        }
        $this->forceFill([
            'password' => Str::password(40), 'remember_token' => null, 'email_verified_at' => $this->freshTimestamp(),
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
        ])->save();
        $this->passkeys()->delete();
        DB::table('sessions')->where('user_id', $this->id)->delete();

        return true;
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
        // A role in any event counts: switching to an event where the login is nobody must not skip the second step.
        return (bool) config('genalpha.require_two_factor') && $this->exists && $this->staffRoles()->exists();
    }
}
