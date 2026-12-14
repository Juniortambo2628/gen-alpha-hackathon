<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteContent extends Model
{
    protected $fillable = ['key', 'value'];

    protected $casts = ['value' => 'array'];

    /** Placeholders in the copy that come from the event settings, e.g. {grand_finale_time}. */
    public const PLACEHOLDERS = ['grand_finale_time', 'toto_tank_time', 'start_time', 'end_time', 'check_in_time', 'day0_briefing_label'];

    /** The copy for a page, in Kiswahili or French when switched on and chosen (missing keys fall back to English). */
    public static function get(string $key): array
    {
        $value = static::query()->where('key', $key)->first()?->value ?? [];
        $locale = app()->getLocale();
        if (array_key_exists($locale, \App\Http\Middleware\SetLocale::EXTRA)) {
            $value = array_replace_recursive($value, static::query()->where('key', "$locale:$key")->first()?->value ?? []);
        }
        $event = Event::query()->exists() ? Event::current() : null;
        if (! $event) {
            return $value;
        }
        $map = [];
        foreach (self::PLACEHOLDERS as $p) {
            $map['{'.$p.'}'] = (string) $event->setting($p, '');
        }
        // The organisation running the event (DECISIONS 122): its name where the copy names who is responsible.
        $map['{organisation}'] = (string) ($event->organisation?->name ?? config('hatua.organisation.name'));
        array_walk_recursive($value, function (&$v) use ($map) {
            if (is_string($v) && str_contains($v, '{')) {
                $v = strtr($v, $map);
            }
        });

        return $value;
    }
}
