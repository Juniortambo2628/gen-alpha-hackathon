<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\StaffController;
use App\Models\Event;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Services\Judging;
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
                // A code by email (DECISIONS 110): on for every staff login with a confirmed email.
                'email' => $user->canUseEmailCode(),
                'maskedEmail' => \App\Messaging\Messenger::maskEmail($user->email),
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

    /**
     * "Check your email" (roadmap v3, J3). The first visit in a session sends the link, so a new
     * login does not have to press a button first; after that, the button sends a fresh one.
     */
    public function verifyNotice(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return redirect()->intended(route($user->homeRoute()));
        }
        if (! $request->session()->get('verify.sent')) {
            $this->sendVerification($request);
        }

        return Inertia::render('Auth/VerifyEmail', [
            'email' => self::maskEmail($user->email),
            'mailOff' => in_array(config('mail.default'), ['log', 'array'], true),
            'emailCodes' => (bool) config('genalpha.two_factor_email'),
        ]);
    }

    public function verifySend(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route($request->user()->homeRoute());
        }
        $this->sendVerification($request);

        return back()->with('success', 'A new link is on its way. It works for 60 minutes.');
    }

    /** The signed link from the email. It must be opened while signed in as the same person. */
    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = $request->user();
        if ((string) $user->getKey() !== $id || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            abort(403, 'This link is for a different staff login. Sign out, then sign in as the person it was sent to.');
        }
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            Audit::record('auth.email_verified', null, ['role' => $user->role]);
        }
        // The password and then this link from the inbox are two steps (DECISIONS 110), when email codes count.
        if ($user->canUseEmailCode()) {
            $request->session()->put('auth.strong', true);
        }
        $setup = $user->needsTwoFactor() && ! $user->secondSteps();
        $next = $setup ? route('account') : route($user->homeRoute());

        return redirect()->to($next)->with('success', $setup
            ? 'Email confirmed. Now set up two-step sign-in: add a passkey or an authenticator app.'
            : 'Email confirmed.');
    }

    private function sendVerification(Request $request): void
    {
        $request->user()->sendEmailVerificationNotification();
        $request->session()->put('verify.sent', true);
    }

    /** j•••@example.org: enough to recognise, not enough to read over a shoulder. */
    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'•••@'.$domain;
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
        $request->session()->put('auth.strong', true); // the person just used the app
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
    public function staff(Request $request): Response
    {
        $me = $request->user();
        // Until there is a Safeguarding Lead, organisers appoint the first (DECISIONS 134).
        $needsLead = ! Event::current()->organisation->hasSafeguardingLead();
        $lead = $me->canSeeNames() || $needsLead;
        $lastSeen = DB::table('sessions')->whereNotNull('user_id')->groupBy('user_id')->selectRaw('user_id, max(last_activity) as last')->pluck('last', 'user_id');

        return Inertia::render('Admin/Staff', [
            'rows' => User::query()->staffHere()->orderBy('name')->get()
                // The staff of this event: its organisation's organisers and Safeguarding Lead, then its own judges and mentors (DECISIONS 120).
                ->sortBy(fn ($u) => array_search($u->role, array_keys(User::ROLES), true), SORT_REGULAR)->values()
                ->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => User::ROLES[$u->role] ?? $u->role,
                    'roleKey' => $u->role,
                    'lens' => $u->judge_lens,
                    'onboarded' => $u->onboarded_at?->diffForHumans(),
                    'disabled' => $u->isDisabled(),
                    // DECISIONS 89: nobody manages their own login here; only the Safeguarding Lead manages that role.
                    'manageable' => ! $me->is($u) && ($u->role !== 'safeguarding_lead' || $lead),
                    // A login that also works for another organisation is theirs too: only its role here is changed here.
                    'shared' => $u->hasRoleElsewhere(),
                    'twoFactor' => $u->hasTwoFactor(),
                    'passkeys' => $u->webAuthnCredentials()->whereNull('disabled_at')->count(),
                    'needsTwoFactor' => $u->needsTwoFactor(),
                    'verified' => $u->hasVerifiedEmail(),
                    'lastActive' => isset($lastSeen[$u->id]) ? Carbon::createFromTimestamp($lastSeen[$u->id])->diffForHumans() : null,
                ]),
            // Asked, not here yet: the email they were invited by, never the name on their login.
            'invitations' => StaffInvitation::query()->where('event_id', Event::current()->id)->where('expires_at', '>', now())->with('user:id,email')->latest('id')->get()
                ->map(fn ($i) => ['id' => $i->id, 'email' => $i->user->email, 'role' => User::ROLES[$i->role] ?? $i->role,
                    'until' => $i->expires_at->format('j M'), 'manageable' => $i->role !== 'safeguarding_lead' || $lead]),
            'needsLead' => $needsLead,
            'roles' => collect(User::ROLES)->except($lead ? [] : ['safeguarding_lead'])
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'lenses' => collect(Judging::panels(Event::current()))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
        ]);
    }

    public function staffResetTwoFactor(Request $request, User $user, TwoFactor $twoFactor): RedirectResponse
    {
        abort_unless($user->role !== null, 404); // staff of this event only (DECISIONS 120)
        abort_if($user->hasRoleElsewhere(), 403, StaffController::SHARED);
        abort_unless($user->hasTwoFactor() || $user->two_factor_secret || $user->hasPasskey(), 404);
        $twoFactor->disable($user);
        $user->flushCredentials();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        Audit::record('staff.two_factor_reset', null, ['role' => $user->role]);

        return back()->with('success', "Two-step sign-in reset for {$user->name}. They sign in with their password and set it up again. Their passkeys are removed too.");
    }
}
