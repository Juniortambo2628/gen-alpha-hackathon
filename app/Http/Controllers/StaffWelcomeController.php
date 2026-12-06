<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** A new or returning staff member sets their password from the emailed link (DECISIONS 89). */
class StaffWelcomeController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        return Inertia::render('Auth/SetPassword', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
        ]);
        $data['email'] = strtolower($data['email']);

        $status = Password::broker('staff_invites')->reset($data, function (User $user, string $password) {
            abort_if($user->isDisabled(), 403, 'This login is switched off.');
            $user->forceFill(['password' => $password, 'remember_token' => null])->save();
            // They opened a link sent to that address, so the address is confirmed.
            $user->markEmailAsVerified();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            Audit::record('staff.password_set', null, ['role' => $user->role]);
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['password' => 'This link has expired or was already used. Ask an organiser for a new one.']);
        }

        return redirect()->route('login')->with('success', 'Password set. Sign in to finish setting up two-step sign-in.');
    }
}
