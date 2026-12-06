<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Messaging\Messenger;
use App\Models\Event;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Staff logins managed from the Staff accounts page (DECISIONS 89): add, change role, switch off and
 * back on, and email a set-password link. Organisers and the Safeguarding Lead, with the password
 * given again. Only the Safeguarding Lead grants or changes the Safeguarding Lead role, because it
 * shows names. Nobody changes their own login here. A login is switched off, never deleted, so
 * scores and the audit log stay whole.
 */
class StaffController extends Controller
{
    public function store(Request $request, Messenger $messenger): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
        ], ['email.unique' => 'There is already a staff login with that email.']);
        $this->mayGrant($request->user(), $data['role']);

        $user = User::query()->create([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'role' => $data['role'],
            // Nobody knows this password: they set their own from the emailed link.
            'password' => Hash::make(Str::password(40)),
        ]);
        Audit::record('staff.added', null, ['role' => $user->role]);
        $this->sendLink($user, $messenger, welcome: true);

        return back()->with('success', "{$user->name} added as ".User::ROLES[$user->role].'. They have an email to set their password (the link works for 3 days).');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->notSelf($request, $user);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
        ]);
        $this->mayGrant($request->user(), $user->role);
        $this->mayGrant($request->user(), $data['role']);

        $from = $user->role;
        $user->update(['name' => trim($data['name']), 'role' => $data['role']]);
        if ($from !== $user->role) {
            // A new role starts from a fresh sign-in, so no open page keeps the old access.
            DB::table('sessions')->where('user_id', $user->id)->delete();
            Audit::record('staff.role_changed', null, ['from' => $from, 'to' => $user->role]);
        }

        return back()->with('success', "Saved {$user->name}.");
    }

    public function disable(Request $request, User $user): RedirectResponse
    {
        $this->notSelf($request, $user);
        $this->mayGrant($request->user(), $user->role);
        $user->forceFill(['disabled_at' => now(), 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        Audit::record('staff.disabled', null, ['role' => $user->role]);

        return back()->with('success', "{$user->name} is switched off and signed out everywhere.");
    }

    public function enable(Request $request, User $user, Messenger $messenger): RedirectResponse
    {
        $this->notSelf($request, $user);
        $this->mayGrant($request->user(), $user->role);
        $user->forceFill(['disabled_at' => null])->save();
        Audit::record('staff.enabled', null, ['role' => $user->role]);

        return back()->with('success', "{$user->name} can sign in again.");
    }

    public function link(Request $request, User $user, Messenger $messenger): RedirectResponse
    {
        $this->notSelf($request, $user);
        $this->mayGrant($request->user(), $user->role);
        abort_if($user->isDisabled(), 422, 'Switch the login back on first.');
        $this->sendLink($user, $messenger, welcome: false);

        return back()->with('success', "Set-password link sent to {$user->name}. It works once, for 3 days.");
    }

    private function sendLink(User $user, Messenger $messenger, bool $welcome): void
    {
        $token = Password::broker('staff_invites')->createToken($user);
        $url = route('staff.welcome', ['token' => $token, 'email' => $user->email]);
        $event = Event::current()->setting('name');
        $role = User::ROLES[$user->role] ?? $user->role;
        $body = $welcome
            ? "Hello {$user->name},\n\nYou have a staff login for {$event} as {$role}. Set your password here (the link works once, for 3 days):\n{$url}\n\nThen sign in at ".route('login').' and set up two-step sign-in with an authenticator app or a passkey.'
            : "Hello {$user->name},\n\nHere is a link to set a new password for your {$event} staff login (it works once, for 3 days):\n{$url}\n\nIf you did not ask for this, tell an organiser.";
        // The log keeps the message without the link: whoever reads Messages must not be able to use it.
        $messenger->send($user->email, null, $event.': '.($welcome ? 'your staff login' : 'set your password'), $body, 'staff_invite', null, str_replace($url, '[set-password link, not kept]', $body));
        Audit::record($welcome ? 'staff.invite_sent' : 'staff.link_sent', null, ['role' => $user->role]);
    }

    /** The Safeguarding Lead role shows names: only a Safeguarding Lead gives it, takes it away or manages such a login. */
    private function mayGrant(User $actor, string $role): void
    {
        abort_if($role === 'safeguarding_lead' && ! $actor->canSeeNames(), 403, 'Only the Safeguarding Lead manages Safeguarding Lead logins.');
    }

    private function notSelf(Request $request, User $user): void
    {
        abort_if($request->user()->is($user), 403, 'You cannot change your own login here.');
    }
}
