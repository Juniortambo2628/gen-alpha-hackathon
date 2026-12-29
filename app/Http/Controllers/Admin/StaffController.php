<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Messaging\Messenger;
use App\Models\Event;
use App\Models\StaffInvitation;
use App\Models\TeamDevice;
use App\Models\User;
use App\Services\Judging;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Staff logins managed from the Staff accounts page (DECISIONS 89): add, change role, switch off and
 * back on, and email a set-password link. Organisers and the Safeguarding Lead, with the password
 * given again. Only the Safeguarding Lead grants or changes the Safeguarding Lead role, because it
 * shows names. Nobody changes their own login here. A login is switched off, never deleted, so
 * scores and the audit log stay whole.
 *
 * Roles belong to the organisation or the event (DECISIONS 120): this page lists and manages the staff of the event
 * that is open, and a login that is nobody here is not found. A login can serve several organisations: adding an
 * email that belongs to another organisation's login sends an invitation (DECISIONS 134); once accepted, only its role
 * here is changed here, never the login itself.
 */
class StaffController extends Controller
{
    public const SHARED = 'This login also works for another organisation, so it is managed by Hatua support. You can change its role here.';

    public function store(Request $request, Messenger $messenger): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:150'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'judge_lens' => ['nullable', Rule::in(array_keys(Judging::panels(Event::current())))],
        ]);
        $this->mayGrant($request->user(), $data['role']);

        $existing = User::query()->where('email', strtolower(trim($data['email'])))->first();
        if ($existing) {
            if ($existing->role !== null) {
                throw ValidationException::withMessages(['email' => 'There is already a staff login with that email.']);
            }
            if (! $existing->hasRoleInOrganisation(Event::current())) {
                $this->invite($request->user(), $existing, $data['role'], $messenger);

                return back()->with('success', "Invitation sent to {$existing->email}. They already have a login, so they join once they accept it (the link works for ".StaffInvitation::DAYS.' days).');
            }
            // Staff of this organisation's other events: known here, so they join this one at once.
            $existing->giveRole($data['role'], Event::current());
            Audit::record('staff.added', null, ['role' => $data['role'], 'existing_login' => true]);

            return back()->with('success', "{$existing->name} already had a login, and is now ".User::ROLES[$data['role']].' here too. They sign in as before.');
        }

        $user = User::query()->create([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'role' => $data['role'],
            'judge_lens' => $data['role'] === 'judge' ? ($data['judge_lens'] ?? null) : null,
            // Nobody knows this password: they set their own from the emailed link.
            'password' => Hash::make(Str::password(40)),
        ]);
        Audit::record('staff.added', null, ['role' => $user->role]);
        self::sendPasswordLink($user, $messenger, welcome: true);

        return back()->with('success', "{$user->name} added as ".User::ROLES[$user->role].'. They have an email to set their password (the link works for 3 days).');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->here($user);
        $this->notSelf($request, $user);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'judge_lens' => ['nullable', Rule::in(array_keys(Judging::panels(Event::current())))],
        ]);
        $this->mayGrant($request->user(), $user->role);
        $this->mayGrant($request->user(), $data['role']);

        $from = $user->role;
        $user->update([
            // The name belongs to the login: another organisation's login keeps its own.
            'name' => $user->hasRoleElsewhere() ? $user->name : trim($data['name']),
            'role' => $data['role'],
            'judge_lens' => $data['role'] === 'judge' ? ($data['judge_lens'] ?? null) : null,
        ]);
        if ($from !== $user->role) {
            // A new role starts from a fresh sign-in, so no open page keeps the old access.
            DB::table('sessions')->where('user_id', $user->id)->delete();
            Audit::record('staff.role_changed', null, ['from' => $from, 'to' => $user->role]);
        }

        return back()->with('success', "Saved {$user->name}.");
    }

    public function disable(Request $request, User $user): RedirectResponse
    {
        $this->here($user, wholeLogin: true);
        $this->notSelf($request, $user);
        $this->mayGrant($request->user(), $user->role);
        $user->forceFill(['disabled_at' => now(), 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        TeamDevice::query()->where('user_id', $user->id)->delete(); // a mentor's team screens stop too (DECISIONS 99)
        Audit::record('staff.disabled', null, ['role' => $user->role]);

        return back()->with('success', "{$user->name} is switched off and signed out everywhere.");
    }

    /**
     * Takes away the login's role here and leaves the login alone (DECISIONS 120): for a login another organisation
     * also uses, this is how one organisation stops it. An organiser or Safeguarding Lead loses the role across this
     * organisation. Access is worked out on every request, so it stops at once.
     */
    public function remove(Request $request, User $user): RedirectResponse
    {
        $this->here($user);
        $this->notSelf($request, $user);
        $this->mayGrant($request->user(), $user->role);
        $from = $user->role;
        $user->giveRole(null, Event::current());
        Audit::record('staff.role_removed', null, ['from' => $from]);

        return back()->with('success', "{$user->name} has no role here now. Their login still works wherever else they have one.");
    }

    public function enable(Request $request, User $user, Messenger $messenger): RedirectResponse
    {
        $this->here($user, wholeLogin: true);
        $this->notSelf($request, $user);
        $this->mayGrant($request->user(), $user->role);
        $user->forceFill(['disabled_at' => null])->save();
        Audit::record('staff.enabled', null, ['role' => $user->role]);

        return back()->with('success', "{$user->name} can sign in again.");
    }

    public function link(Request $request, User $user, Messenger $messenger): RedirectResponse
    {
        $this->here($user);
        $this->notSelf($request, $user);
        $this->mayGrant($request->user(), $user->role);
        abort_if($user->isDisabled(), 422, 'Switch the login back on first.');
        self::sendPasswordLink($user, $messenger, welcome: false);

        return back()->with('success', "Set-password link sent to {$user->name}. It works once, for 3 days.");
    }

    /**
     * Add many mentors and judges at once (DECISIONS 92): one person per line, "name, email, role, lens",
     * pasted by an organiser (copied from a spreadsheet, tabs work too). Nobody is emailed yet: the onboarding email is its own
     * button, so the list can be checked first. The names never live in the repository.
     */
    public function import(Request $request, Messenger $messenger): RedirectResponse
    {
        $request->validate(['rows' => ['required', 'string', 'max:30000']], ['rows.required' => 'Paste or choose a list first.']);
        $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', trim($request->string('rows'))), fn ($l) => trim($l) !== ''));
        if (count($lines) > 200) {
            return back()->withErrors(['rows' => 'Add at most 200 people at a time.']);
        }
        $roles = ['judge' => 'judge', 'judges' => 'judge', 'mentor' => 'mentor', 'mentors' => 'mentor', 'organiser' => 'organiser', 'organizer' => 'organiser'];
        $lenses = ['law' => 'law', 'legal' => 'law', 'lawyer' => 'law', 'tech' => 'tech', 'technology' => 'tech', 'technical' => 'tech'];
        $panels = Judging::panels(Event::current()); // the event's own panels, by key or name (DECISIONS 129)
        foreach ($panels as $key => $label) {
            $lenses[strtolower($key)] = $key;
            $lenses[strtolower($label)] = $key;
        }
        $lenses = array_filter($lenses, fn ($key) => isset($panels[$key]));
        $added = $skipped = $invited = 0;
        $problems = [];
        foreach ($lines as $i => $line) {
            $cells = array_map('trim', str_getcsv($line, str_contains($line, "\t") ? "\t" : ','));
            [$name, $email, $role, $lens] = array_pad($cells, 4, '');
            $email = strtolower($email);
            if ($i === 0 && ! str_contains($email, '@')) {
                continue; // a header row
            }
            $role = $roles[strtolower($role)] ?? ($role === '' ? 'mentor' : null);
            if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($name) > 80 || mb_strlen($email) > 150) {
                $problems[] = 'line '.($i + 1).': needs a name and a valid email';

                continue;
            }
            if (! $role) {
                $problems[] = 'line '.($i + 1).': the role must be judge, mentor or organiser';

                continue;
            }
            $existing = User::query()->where('email', $email)->first();
            if ($existing && $existing->role !== null) {
                $skipped++;

                continue;
            }
            if ($existing) {
                // Another organisation's login is asked first (DECISIONS 134); this organisation's own joins at once.
                if (! $existing->hasRoleInOrganisation(Event::current())) {
                    $this->invite($request->user(), $existing, $role, $messenger);
                    $invited++;

                    continue;
                }
                $existing->giveRole($role, Event::current());
                $added++;

                continue;
            }
            User::query()->create([
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'judge_lens' => $role === 'judge' ? ($lenses[strtolower($lens)] ?? null) : null,
                'password' => Hash::make(Str::password(40)),
            ]);
            $added++;
        }
        Audit::record('staff.imported', null, ['added' => $added, 'invited' => $invited, 'skipped' => $skipped, 'problems' => count($problems)]);

        $message = "Added {$added}.".($skipped ? " {$skipped} already had a login." : '').($invited ? " Invited {$invited} who already have a login: they join once they accept." : '').' Nobody you added has been emailed yet: send the onboarding email when the list looks right.';
        if ($problems) {
            return back()->with('success', $message)->withErrors(['rows' => 'Not added: '.implode('; ', array_slice($problems, 0, 10)).(count($problems) > 10 ? '; and more' : '')]);
        }

        return back()->with('success', $message);
    }

    /** The onboarding email for one mentor or judge (DECISIONS 92). */
    public function onboard(Request $request, User $user, Messenger $messenger): RedirectResponse
    {
        $this->here($user);
        $this->notSelf($request, $user);
        $this->mayGrant($request->user(), $user->role);
        abort_if($user->isDisabled(), 422, 'Switch the login back on first.');
        $this->sendOnboarding($user, $messenger);

        return back()->with('success', "Onboarding email sent to {$user->name}. Its set-password link works once, for 3 days.");
    }

    /** The onboarding email for every active mentor and judge who has not had it yet. */
    public function onboardAll(Request $request, Messenger $messenger): RedirectResponse
    {
        $people = User::query()->withRole(['judge', 'mentor'])->whereNull('disabled_at')->whereNull('onboarded_at')
            ->whereKeyNot($request->user()->id)->orderBy('name')->limit(200)->get();
        foreach ($people as $user) {
            $this->sendOnboarding($user, $messenger);
        }

        return back()->with('success', $people->isEmpty()
            ? 'Every mentor and judge has had the onboarding email already.'
            : "The onboarding email is on its way to {$people->count()} ".($people->count() === 1 ? 'person' : 'people').'. Messages shows how many are still to go.');
    }

    private function sendOnboarding(User $user, Messenger $messenger): void
    {
        $e = Event::current();
        $token = Password::broker('staff_invites')->createToken($user);
        $url = route('staff.welcome', ['token' => $token, 'email' => $user->email]);
        $name = $e->setting('name');
        $question = collect($e->tracks())->pluck('question')->filter()->implode(' Or: ');
        $shortlist = (int) $e->setting('shortlist', 5);
        $role = User::ROLES[$user->role] ?? $user->role;

        $guide = match ($user->role) {
            'judge' => implode("\n", array_filter([
                'Your part as a judge:',
                '- Every team writes one rule a law could include and builds a phone-screen prototype that shows the rule working.',
                match (true) {
                    ! isset(Judging::panels($e)[$user->judge_lens]) => '- You score every criterion.',
                    $user->judge_lens === 'law' && ! $e->setting('panels') => '- You are on the law panel: you score the rule (is it clear, fair and something a law could really say?) plus the shared criteria.',
                    $user->judge_lens === 'tech' && ! $e->setting('panels') => '- You are on the tech panel: you score the prototype and how buildable it is, plus the shared criteria.',
                    default => '- You are on the '.Judging::panels($e)[$user->judge_lens].' panel: you score its criteria, plus the shared ones.',
                },
                '- Before the event, score the practice deck on the platform so the panel can check it scores alike.',
                "- During the morning you score every team's deck on the platform. The top {$shortlist} are shortlisted and pitch live, and you score each pitch.",
                '- Teams are shown by team name and code only. Please keep feedback kind and specific: these are young people.',
            ])),
            'mentor' => implode("\n", [
                'Your part as a mentor:',
                '- You help a team of teens through the steps on their team screen: the problem, the rule, the prototype, how children get a say, and the one-line pitch.',
                '- Ask questions rather than give answers: the ideas must be theirs.',
                '- All contact with teens happens in the room, with staff present. Please do not swap phone numbers or social media handles with them.',
                '- If anything worries you about a child, tell the Safeguarding Lead straight away.',
            ]),
            default => '',
        };

        $body = "Hello {$user->name},\n\n"
            ."Thank you for joining {$name} as {$role}.\n\n"
            .'When: '.$e->setting('date_label').', '.$e->setting('start_time').' to '.$e->setting('end_time')."\n"
            .'Where: '.$e->setting('venue')."\n\n"
            .($question ? "Today's question for the teens: {$question}\n\n" : '')
            .($guide ? $guide."\n\n" : '')
            ."Your login:\n1. Set your password here (the link works once, for 3 days):\n{$url}\n"
            .'2. Sign in at '.route('login').". After your password we email you a 6-digit code (or add a passkey or an app on Your account for next time).\n"
            ."3. Open My day: it lists what to do before and during the event.\n\n"
            .'Questions? Write to '.$e->setting('contact_email').'.';

        $messenger->send($user->email, null, "{$name}: welcome, {$role}", $body, 'staff_onboarding', null, str_replace($url, '[set-password link, not kept]', $body));
        $user->forceFill(['onboarded_at' => now()])->save();
        Audit::record('staff.onboarded', null, ['role' => $user->role]);
    }

    /** Offers a role to a login of another organisation (DECISIONS 134). Its name is not shown: only the email we were given. */
    private function invite(User $by, User $user, string $role, Messenger $messenger): void
    {
        $event = Event::current();
        $token = Str::random(48);
        StaffInvitation::query()->updateOrCreate(['event_id' => $event->id, 'user_id' => $user->id], [
            'invited_by' => $by->id, 'role' => $role, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(StaffInvitation::DAYS),
        ]);
        $url = route('staff.invitation', $token);
        $organisation = $event->organisation->name;
        // Nobody has confirmed this address yet, so the login may be somebody else's making: its owner sets a password
        // of their own first, which ends whatever was set up before (DECISIONS 141).
        $first = $user->hasVerifiedEmail() ? null : route('staff.welcome', ['token' => Password::broker('staff_invites')->createToken($user), 'email' => $user->email]);
        $body = "Hello,\n\n{$organisation} invites you to join {$event->setting('name')} as ".User::ROLES[$role].".\n\n"
            .'You already have a login with this email address. Open this link and sign in to accept or decline (it works for '.StaffInvitation::DAYS." days):\n{$url}\n\n"
            .($first ? "First set a password of your own here (the link works once, for 3 days):\n{$first}\n\n" : '')
            .'Until you accept, they see only your email address. If you do not know them, ignore this email.';
        $messenger->send($user->email, null, "{$organisation} invites you to join {$event->setting('name')}", $body, 'staff_invitation', null, str_replace([$url, (string) $first], ['[invitation link, not kept]', '[set-password link, not kept]'], $body));
        Audit::record('staff.invited', null, ['role' => $role]);
    }

    public function cancelInvitation(Request $request, StaffInvitation $invitation): RedirectResponse
    {
        abort_unless($invitation->event_id === Event::current()->id, 404);
        $this->mayGrant($request->user(), $invitation->role);
        $invitation->delete();
        Audit::record('staff.invite_cancelled', null, ['role' => $invitation->role]);

        return back()->with('success', 'Invitation cancelled. Its link no longer works.');
    }

    public static function sendPasswordLink(User $user, Messenger $messenger, bool $welcome): void
    {
        $token = Password::broker('staff_invites')->createToken($user);
        $url = route('staff.welcome', ['token' => $token, 'email' => $user->email]);
        $event = Event::current()->setting('name');
        $role = User::ROLES[$user->role] ?? $user->role;
        $body = $welcome
            ? "Hello {$user->name},\n\nYou have a staff login for {$event} as {$role}. Set your password here (the link works once, for 3 days):\n{$url}\n\nThen sign in at ".route('login').'. After your password we email you a 6-digit code (or add a passkey or an app on Your account for next time).'
            : "Hello {$user->name},\n\nHere is a link to set a new password for your {$event} staff login (it works once, for 3 days):\n{$url}\n\nIf you did not ask for this, tell an organiser.";
        // The log keeps the message without the link: whoever reads Messages must not be able to use it.
        $messenger->send($user->email, null, $event.': '.($welcome ? 'your staff login' : 'set your password'), $body, 'staff_invite', null, str_replace($url, '[set-password link, not kept]', $body));
        Audit::record($welcome ? 'staff.invite_sent' : 'staff.link_sent', null, ['role' => $user->role]);
    }

    /**
     * The Safeguarding Lead role shows names: only a Safeguarding Lead gives it, takes it away or manages such a login.
     * Until an organisation has one, its organisers appoint the first (DECISIONS 134).
     */
    private function mayGrant(User $actor, ?string $role): void
    {
        abort_if($role === 'safeguarding_lead' && ! $actor->canSeeNames() && Event::current()->organisation->hasSafeguardingLead(),
            403, 'Only the Safeguarding Lead manages Safeguarding Lead logins.');
    }

    /**
     * Only this event's staff are managed here: anyone else is not found (DECISIONS 120). Switching a login off or
     * on acts on the whole login, so not on one another organisation also uses. (A password link only goes to the
     * login's own email, so any organisation it works for may send one.)
     */
    private function here(User $user, bool $wholeLogin = false): void
    {
        abort_if($user->role === null, 404);
        abort_if($wholeLogin && $user->hasRoleElsewhere(), 403, self::SHARED);
    }

    private function notSelf(Request $request, User $user): void
    {
        abort_if($request->user()->is($user), 403, 'You cannot change your own login here.');
    }
}
