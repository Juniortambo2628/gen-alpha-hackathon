<?php

namespace App\Http\Middleware;

use App\Models\Event;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Kiswahili on the public pages, only once an organiser has switched it on (after review). */
class SetLocale
{
    public const LOCALES = ['en', 'sw'];

    public function handle(Request $request, Closure $next): Response
    {
        $wanted = $request->hasSession() ? $request->session()->get('locale') : null;
        app()->setLocale($wanted === 'sw' && self::kiswahiliOn() ? 'sw' : 'en');

        return $next($request);
    }

    public static function kiswahiliOn(): bool
    {
        try {
            return (bool) Event::current()->setting('kiswahili', false);
        } catch (Throwable) {
            return false;
        }
    }
}
