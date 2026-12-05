<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;

class Event extends Model
{
    protected $fillable = ['slug', 'name', 'settings', 'overrides'];

    protected $casts = ['settings' => 'array', 'overrides' => 'array'];

    private static ?Event $current = null;

    /** The one event (workspace) this prototype runs. */
    public static function current(): self
    {
        if (static::$current && static::$current->exists) {
            return static::$current;
        }

        return static::$current = static::query()->where('slug', config('event.slug'))->first()
            ?? static::query()->firstOrFail();
    }

    public static function forgetCurrent(): void
    {
        static::$current = null;
    }

    /** Repo defaults (config/event.php) with the organisers' overrides on top. */
    public static function mergeSettings(array $defaults, ?array $overrides): array
    {
        return array_replace_recursive($defaults, $overrides ?? []);
    }

    /** Saves the organisers' overrides and refreshes the merged settings. */
    public function applyOverrides(array $overrides): void
    {
        $this->overrides = $overrides ?: null;
        $this->settings = self::mergeSettings(config('event'), $overrides);
        $this->save();
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->settings ?? [], $key, $default);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    /** Facts safe to show on public pages. */
    public function publicFacts(): array
    {
        return Arr::only($this->settings, [
            'name', 'festival', 'festival_long', 'date', 'date_label', 'venue', 'hall', 'start_time', 'end_time',
            'check_in_time', 'doors_open_time', 'toto_tank_time', 'grand_finale_time', 'day0_briefing_label',
            'feedback_date', 'data_deletion_date', 'ticket_note', 'ticket_url', 'contact_email', 'contact_phone',
            'counties', 'team_size',
        ]);
    }
}
