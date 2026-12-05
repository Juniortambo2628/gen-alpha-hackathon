<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Staff account: password confirmation and signed-in devices (roadmap v3, J2). */
class AccountController extends Controller
{
    public function show(Request $request): Response
    {
        $others = DB::table('sessions')
            ->where('user_id', $request->user()->id)
            ->where('id', '!=', $request->session()->getId())
            ->orderByDesc('last_activity')
            ->get(['user_agent', 'last_activity']);

        return Inertia::render('Account/Show', [
            'role' => $request->user()->role,
            'others' => $others->map(fn ($s) => [
                'device' => self::device((string) $s->user_agent),
                'lastActive' => Carbon::createFromTimestamp($s->last_activity)->diffForHumans(),
            ])->values(),
        ]);
    }

    public function confirmForm(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->has('confirm')) {
            return redirect()->route('account');
        }

        return Inertia::render('Auth/ConfirmPassword', [
            'back' => $request->session()->get('confirm.back'),
        ]);
    }

    public function confirm(Request $request): RedirectResponse|\Symfony\Component\HttpFoundation\Response
    {
        $request->validate(['password' => ['required', 'string']]);
        $key = 'confirm:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['password' => 'Too many attempts. Try again in a minute.']);
        }
        if (! Hash::check($request->input('password'), $request->user()->password)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['password' => 'That password is not right.']);
        }
        RateLimiter::clear($key);
        $request->session()->put('auth.password_confirmed_at', time());

        $intent = $request->session()->pull('confirm', []);
        $back = $intent['back'] ?? route($request->user()->homeRoute());

        return match ($intent['kind'] ?? 'action') {
            'page' => Inertia::location($intent['url'] ?? $back),
            'download' => redirect($back)->with('download', $intent['url'] ?? null)->with('success', 'Password confirmed. Your download is starting.'),
            default => redirect($back)->with('success', 'Password confirmed. Press the button again to go ahead.'),
        };
    }

    /** Ends every other session of this login, and any "keep me signed in" cookie elsewhere. */
    public function signOutOthers(Request $request): RedirectResponse
    {
        $user = $request->user();
        $n = DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        $remembered = $request->hasCookie(Auth::guard()->getRecallerName());
        $user->setRememberToken(Str::random(60));
        $user->save();
        if ($remembered) {
            Auth::login($user, true); // a fresh cookie for this device only
        }
        Audit::record('account.sign_out_others', null, ['sessions' => $n]);

        return back()->with('success', $n ? "Signed out {$n} other ".($n === 1 ? 'device' : 'devices').'.' : 'No other devices were signed in. Any "keep me signed in" elsewhere is cancelled.');
    }

    private static function device(string $ua): string
    {
        $browser = collect(['Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari'])
            ->first(fn ($name, $needle) => str_contains($ua, $needle)) ?? 'Browser';
        $os = collect(['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS' => 'Mac', 'Linux' => 'Linux'])
            ->first(fn ($name, $needle) => str_contains($ua, $needle)) ?? 'unknown system';

        return "{$browser} on {$os}";
    }
}
