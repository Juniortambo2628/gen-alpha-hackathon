<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TwoFactor;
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

        $user = $request->user();
        $pending = $user->two_factor_secret && ! $user->two_factor_confirmed_at;

        return Inertia::render('Account/Show', [
            'role' => $user->role,
            'twoFactor' => [
                'enabled' => $user->hasTwoFactor(),
                'required' => $user->needsTwoFactor(),
                'pending' => $pending,
                'qr' => $pending ? app(TwoFactor::class)->qrSvg($user) : null,
                'secret' => $pending ? trim(chunk_split($user->two_factor_secret, 4, ' ')) : null,
                'recoveryLeft' => $user->hasTwoFactor() ? count($user->two_factor_recovery_codes ?? []) : null,
                'recoveryCodes' => $request->session()->get('recovery_codes'),
            ],
            'passkeys' => $user->webAuthnCredentials()->whereNull('disabled_at')->latest()->get()->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->alias ?: 'Passkey',
                'added' => $c->created_at?->format('j M Y'),
            ])->values(),
            'passkeyStrong' => (bool) $request->session()->get('auth.strong'),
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

    /** Two-step sign-in (roadmap v3, J3) */
    public function twoFactorBegin(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $twoFactor->begin($request->user());

        return redirect()->route('account')->with('success', 'Scan the code with your authenticator app, then type the 6-digit code it shows.');
    }

    public function twoFactorConfirm(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);
        $key = 'two-factor-setup:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw ValidationException::withMessages(['code' => 'Too many attempts. Try again in a minute.']);
        }
        $codes = $twoFactor->confirm($request->user(), (string) $request->input('code'));
        if (! $codes) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the time on your phone is set automatically, and try the newest code.']);
        }
        RateLimiter::clear($key);
        Audit::record('account.two_factor', null, ['result' => 'on']);

        return redirect()->route('account')->with('recovery_codes', $codes)->with('success', 'Two-step sign-in is on.');
    }

    public function twoFactorRecoveryCodes(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        abort_unless($request->user()->hasTwoFactor(), 404);
        $codes = $twoFactor->regenerateRecoveryCodes($request->user());
        Audit::record('account.two_factor', null, ['result' => 'new recovery codes']);

        return redirect()->route('account')->with('recovery_codes', $codes)->with('success', 'New recovery codes made. The old ones no longer work.');
    }

    public function twoFactorDisable(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $twoFactor->disable($request->user());
        Audit::record('account.two_factor', null, ['result' => 'off']);

        return redirect()->route('account')->with('success', $request->user()->needsTwoFactor()
            ? 'Two-step sign-in is off. Your role needs it, so set it up again with your new phone.'
            : 'Two-step sign-in is off.');
    }

    /** Accounts view (roadmap v3, J3): staff logins and their two-step status, for organisers. */
    public function staff(): Response
    {
        $lastSeen = DB::table('sessions')->whereNotNull('user_id')->groupBy('user_id')->selectRaw('user_id, max(last_activity) as last')->pluck('last', 'user_id');

        return Inertia::render('Admin/Staff', [
            'rows' => User::query()->orderByRaw("case role when 'organiser' then 1 when 'safeguarding_lead' then 2 when 'judge' then 3 else 4 end")->orderBy('name')->get()
                ->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => User::ROLES[$u->role] ?? $u->role,
                    'twoFactor' => $u->hasTwoFactor(),
                    'passkeys' => $u->webAuthnCredentials()->whereNull('disabled_at')->count(),
                    'needsTwoFactor' => $u->needsTwoFactor(),
                    'lastActive' => isset($lastSeen[$u->id]) ? Carbon::createFromTimestamp($lastSeen[$u->id])->diffForHumans() : null,
                ]),
        ]);
    }

    public function staffResetTwoFactor(Request $request, User $user, TwoFactor $twoFactor): RedirectResponse
    {
        abort_unless($user->hasTwoFactor() || $user->two_factor_secret || $user->hasPasskey(), 404);
        $twoFactor->disable($user);
        $user->flushCredentials();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        Audit::record('staff.two_factor_reset', null, ['role' => $user->role]);

        return back()->with('success', "Two-step sign-in reset for {$user->name}. They sign in with their password and set it up again. Their passkeys are removed too.");
    }
}
