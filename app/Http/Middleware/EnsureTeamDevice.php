<?php

namespace App\Http\Middleware;

use App\Models\TeamDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Team workspace routes: the browser must have joined a team (main screen join code, or a teen's own pass).
 * A teen's device stops working if they are withdrawn or moved to another team.
 */
class EnsureTeamDevice
{
    public const SESSION_KEY = 'team_device';

    public function handle(Request $request, Closure $next): Response
    {
        $device = self::resolve($request);
        if (! $device) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Join your team first.', 'rejoin' => true], 401);
            }

            return redirect()->route('team.join');
        }
        if (! $device->last_seen_at || $device->last_seen_at->lt(now()->subMinute())) {
            $device->forceFill(['last_seen_at' => now()])->save();
        }
        $request->attributes->set('team_device', $device);

        return $next($request);
    }

    public static function resolve(Request $request): ?TeamDevice
    {
        $device = TeamDevice::findByToken($request->session()->get(self::SESSION_KEY));
        if (! $device) {
            return null;
        }
        $device->loadMissing('team', 'registration');
        $reg = $device->registration;
        $valid = $device->team && (! $device->registration_id
            || ($reg && $reg->team_id === $device->team_id && $reg->status === 'checked_in'));
        if (! $valid) {
            $device->delete();
            $request->session()->forget(self::SESSION_KEY);

            return null;
        }

        return $device;
    }
}
