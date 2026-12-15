<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Laravel's `throttle:20,1` counts every such route for a signed-in user in one bucket, so registering families at
 * the desk used up the budget for importing a school list, and a mentor's nudges used up their rep picks. Each
 * route gets its own count here (DECISIONS 113). Named limiters (`throttle:team-join`) already have their own keys.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();
        $where = $route ? ($route->getName() ?: implode('|', $route->methods()).' '.$route->uri()) : '';

        return sha1(parent::resolveRequestSignature($request).'|'.$where);
    }
}
