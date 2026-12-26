<?php

namespace App\Http\Controllers;

use App\Models\StaffInvitation;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Somebody with a login answers another organisation's offer of a role (DECISIONS 134). */
class StaffInvitationController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $invitation = StaffInvitation::open($token);
        // For the login it was sent to only; anyone else learns nothing about it.
        if (! $invitation || $invitation->user_id !== $request->user()->id) {
            return Inertia::render('Auth/StaffInvitation', ['invitation' => null, 'email' => $request->user()->email]);
        }

        return Inertia::render('Auth/StaffInvitation', [
            'email' => $request->user()->email,
            'invitation' => [
                'token' => $token,
                'organisation' => $invitation->event->organisation->name,
                'event' => $invitation->event->setting('name'),
                'role' => User::ROLES[$invitation->role],
            ],
        ]);
    }

    public function answer(Request $request, string $token): RedirectResponse
    {
        $accept = $request->validate(['accept' => ['required', 'boolean']])['accept'];
        $user = $request->user();

        return DB::transaction(function () use ($token, $user, $accept) {
            $invitation = StaffInvitation::query()->whereKey(StaffInvitation::open($token)?->id)->lockForUpdate()->first();
            abort_unless($invitation && $invitation->user_id === $user->id, 404);
            $event = $invitation->event;
            $invitation->delete();

            if (! $accept) {
                Audit::record('staff.invite_declined', null, ['role' => $invitation->role], $event);

                return redirect()->route('my-day')->with('success', 'Invitation declined.');
            }
            // An organiser may offer the Safeguarding Lead role only while there is none: not one kept for later.
            abort_if($invitation->role === 'safeguarding_lead' && $event->organisation->hasSafeguardingLead()
                && $invitation->inviter?->roleIn($event) !== 'safeguarding_lead', 403, 'This organisation has a Safeguarding Lead now: ask them to invite you.');
            if ($user->roleIn($event) === null) {
                $user->giveRole($invitation->role, $event);
                Audit::record('staff.invite_accepted', null, ['role' => $invitation->role], $event);
            }

            return redirect('/e/'.$event->slug.'/my-day')->with('success', "You are now {$event->organisation->name}'s ".User::ROLES[$user->roleIn($event)].'.');
        });
    }
}
