<?php

namespace App\Models;

use App\Services\Plans;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An organisation running hackathons on Hatua: a school, a network, an NGO (ROADMAP-V5 B1, DECISIONS 117). It owns
 * its events. For now one install serves one organisation, named in config/hatua.php.
 */
class Organisation extends Model
{
    protected $fillable = ['name', 'slug', 'brand', 'profile', 'plan', 'plan_period', 'plan_paid_until', 'billing_email'];

    protected $casts = ['brand' => 'array', 'profile' => 'array', 'domain_verified_at' => 'datetime', 'plan_paid_until' => 'datetime', 'plan_reminded_at' => 'datetime'];

    protected $hidden = ['domain_token'];

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Paid plan time waiting for the current plan to end, in the order it starts (DECISIONS 134). */
    public function planQueue(): HasMany
    {
        return $this->hasMany(PlanTime::class)->orderBy('position')->orderBy('id');
    }

    /** Whether somebody here already holds the Safeguarding Lead role: signed up, and not switched off. */
    public function hasSafeguardingLead(): bool
    {
        return User::query()->whereNull('disabled_at')
            ->when(config('genalpha.require_email_verification'), fn ($q) => $q->whereNotNull('email_verified_at'))
            ->whereIn('id', StaffRole::query()->select('user_id')->where('organisation_id', $this->id)->where('role', 'safeguarding_lead'))
            ->exists();
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** The event its own address opens when the browser chose none of its events: its newest. */
    public function homeEvent(): ?Event
    {
        return $this->events()->where('status', Event::PUBLISHED)->orderByDesc('id')->first()
            ?? $this->events()->orderByDesc('id')->first();
    }

    /** Its own addresses (DECISIONS 124): the subdomain of the Hatua site, and its own domain once checked. */
    public function addresses(): array
    {
        $base = config('hatua.base_domain');

        return array_values(array_filter([
            $base ? "{$this->slug}.{$base}" : null,
            $this->domain && $this->domain_verified_at ? $this->domain : null,
        ]));
    }

    /** The install's own organisation: made the first time it is needed, on Enterprise (DECISIONS 131). */
    public static function default(): self
    {
        return static::query()->firstOrCreate(
            ['slug' => config('hatua.organisation.slug')],
            ['name' => config('hatua.organisation.name'), 'plan' => 'enterprise'],
        );
    }

    /** Its plan as it applies today (DECISIONS 131): see App\Services\Plans. */
    public function currentPlan(): array
    {
        return Plans::of($this);
    }
}
