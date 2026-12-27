<?php

namespace App\Models;

use App\Support\OrgProfile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class SiteContent extends Model
{
    protected $fillable = ['key', 'value'];

    protected $casts = ['value' => 'array'];

    /** Placeholders in the copy that come from the event settings, e.g. {grand_finale_time}. */
    public const PLACEHOLDERS = ['grand_finale_time', 'toto_tank_time', 'start_time', 'end_time', 'check_in_time', 'day0_briefing_label',
        // The event's own facts (DECISIONS 125), so an event made from the GenAlpha template shows its name, day and hall.
        'name', 'festival', 'hall', 'venue'];

    /**
     * What organisers may reword for their own event (B3 stage 2), page by page. Their words replace the copy
     * in every language, and placeholders such as {name} still work in them.
     */
    public const EDITABLE = [
        'home' => ['title' => 'Home page tagline', 'intro' => 'Home page introduction'],
        'how' => ['title' => 'How it works heading', 'intro' => 'How it works introduction'],
        'register' => ['title' => 'Register page heading', 'intro' => 'Register page introduction'],
    ];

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
        // The festival's law, partners and programme are true of the festival only (DECISIONS 143).
        if (! OrgProfile::festival($event->organisation)) {
            foreach (self::general($key, $locale) as $field => $text) {
                Arr::set($value, $field, $text);
            }
        }
        foreach ((array) $event->setting("copy.$key", []) as $field => $text) {
            if (isset(self::EDITABLE[$key][$field]) && is_string($text) && trim($text) !== '') {
                $value[$field] = $text;
            }
        }
        $map = [];
        foreach (self::PLACEHOLDERS as $p) {
            $map['{'.$p.'}'] = (string) $event->setting($p, '');
        }
        [$map['{age_min}'], $map['{age_max}']] = array_map(strval(...), $event->ages());
        $map['{team_max}'] = (string) $event->setting('team_size.max', 8);
        // The day, written in the page's language: {date_day} "Sunday 13 December", {date_long} with the year,
        // {date_short} "13 December" (Kiswahili "Jumapili 13 Desemba", French "Dimanche 13 décembre").
        if ($date = $event->setting('date')) {
            $day = \Illuminate\Support\Carbon::parse($date)->locale(app()->getLocale());
            $map['{date_day}'] = mb_convert_case(mb_substr($day->isoFormat('dddd'), 0, 1), MB_CASE_UPPER).mb_substr($day->isoFormat('dddd D MMMM'), 1);
            $map['{date_long}'] = $map['{date_day}'].' '.$day->year;
            $map['{date_short}'] = $day->isoFormat('D MMMM');
        }
        // The day its personal data goes, as its own purge does it (DECISIONS 133).
        if ($gone = $event->setting('data_deletion_date')) {
            $map['{deletion_date}'] = \Illuminate\Support\Carbon::parse($gone)->locale(app()->getLocale())->isoFormat('D MMMM YYYY');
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

    /** What a page says for any other organisation's event, as dotted field => words (database/content/general.php). */
    private static function general(string $key, string $locale): array
    {
        $file = array_key_exists($locale, \App\Http\Middleware\SetLocale::EXTRA) ? "general.$locale.php" : 'general.php';

        return (require database_path("content/$file"))[$key] ?? [];
    }
}
