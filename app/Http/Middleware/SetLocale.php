<?php

namespace App\Http\Middleware;

use App\Models\Event;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Kiswahili and French on the public pages, each only once an organiser has switched it on (after review). */
class SetLocale
{
    public const LOCALES = ['en', 'sw', 'fr'];

    /** Each extra language, its name in itself, and the Event setting that switches it on. */
    public const EXTRA = ['sw' => ['Kiswahili', 'kiswahili'], 'fr' => ['Français', 'french']];

    public function handle(Request $request, Closure $next): Response
    {
        $wanted = $request->hasSession() ? $request->session()->get('locale') : null;
        app()->setLocale(is_string($wanted) && self::on($wanted) ? $wanted : 'en');

        return $next($request);
    }

    public static function kiswahiliOn(): bool
    {
        return self::on('sw');
    }

    /** Whether a language can be chosen: English always, the others once switched on. */
    public static function on(string $locale): bool
    {
        if ($locale === 'en') {
            return true;
        }
        if (! isset(self::EXTRA[$locale])) {
            return false;
        }
        try {
            return (bool) Event::current()->setting(self::EXTRA[$locale][1], false);
        } catch (Throwable) {
            return false;
        }
    }

    /** The languages a visitor can pick, or null when only English is on (no switch is shown). */
    public static function languages(): ?array
    {
        $on = collect(self::EXTRA)->filter(fn ($l, $code) => self::on($code))->map(fn ($l) => $l[0])->all();

        return $on ? ['en' => 'English'] + $on : null;
    }
}
