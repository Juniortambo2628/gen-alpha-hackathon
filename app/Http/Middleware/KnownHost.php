<?php

namespace App\Http\Middleware;

use App\Support\Hosts;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Links, in pages and in emails, only ever point at an address of ours (DECISIONS 133): the install's own, an
 * organisation's subdomain, or a checked domain. A page asked for on any other address opens on the install's own;
 * anything else is answered there, with links to the install's own.
 */
class KnownHost
{
    /** Asked by the web server itself, on whatever address it uses. */
    private const ANY_ADDRESS = ['_domains/*', '_deploy/*'];

    public function handle(Request $request, Closure $next): Response
    {
        Hosts::forget();
        $known = app()->environment('local') || Hosts::isInstall($request->getHost()) || Hosts::organisation($request->getHost());
        $own = rtrim((string) config('app.url'), '/');
        URL::forceRootUrl($known ? null : $own);

        if (! $known && $request->isMethodSafe() && ! $request->expectsJson() && ! $request->is(...self::ANY_ADDRESS)) {
            return redirect()->away($own.$request->getRequestUri());
        }

        return $next($request);
    }
}
