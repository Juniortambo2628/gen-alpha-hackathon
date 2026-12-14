<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\FamilyController;
use App\Models\Event;
use App\Models\Household;
use App\Models\Kiosk;
use App\Services\ConsentPaths;
use App\Services\FamilyRegistrar;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The walk-in kiosk (ROADMAP-V5 A2, DECISIONS 116). A tablet at the door, started by an organiser from a one-time
 * link, where people who did not register beforehand register themselves while the queue moves: an adult for
 * themselves, or a parent for their children. It shows a code to take to the check-in desk, then clears itself.
 * Nobody signs in on it, and it only ever shows the form and the code just made.
 */
class KioskController extends Controller
{
    /** The start link. Opening it only asks: link previews in chat apps open links too, and must not use it up. */
    public function start(string $token): Response
    {
        $kiosk = Kiosk::query()->where('start_hash', hash('sha256', $token))->where('start_expires_at', '>', now())
            ->whereNull('stopped_at')->where('event_id', Event::current()->id)->first();

        return Inertia::render('Kiosk/Start', ['name' => $kiosk?->name, 'token' => $kiosk ? $token : null]);
    }

    public function startStore(Request $request, string $token): RedirectResponse
    {
        $started = Kiosk::start($token);
        if (! $started) {
            return redirect()->route('kiosk.start', $token);
        }
        [$kiosk, $key] = $started;
        // The tablet becomes the kiosk: whoever was signed in on it is signed out, so the door never sees a dashboard.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Audit::record('kiosk.started', $kiosk->name);

        return redirect()->route('kiosk')->withCookie(cookie(Kiosk::COOKIE, $key, Kiosk::KEY_HOURS * 60, '/', null, null, true, false, 'lax'));
    }

    public function show(Request $request): Response
    {
        $kiosk = Kiosk::fromRequest($request);
        $event = Event::current();

        return Inertia::render('Kiosk/Show', [
            'kiosk' => $kiosk ? ['name' => $kiosk->name] : null,
            'eventName' => $event->setting('name'),
            'ageOfMajority' => ConsentPaths::ageOfMajority(),
            'selfOn' => ConsentPaths::selfOn(),
            'schoolOn' => ConsentPaths::schoolOn(),
            'options' => $kiosk ? FamilyController::options() : null,
            'done' => $kiosk ? session('kiosk_done') : null,
        ]);
    }

    public function storeSelf(Request $request, ConsentPaths $paths): RedirectResponse
    {
        $kiosk = $this->kiosk($request);
        abort_unless(ConsentPaths::selfOn(), 404);
        [$rules, $messages] = ConsentPaths::selfRules(false);
        $registration = $paths->registerSelf($request->validate($rules, $messages), 'kiosk');
        $this->counted($kiosk, $registration->code);

        return redirect()->route('kiosk')->with('kiosk_done', [
            'kind' => 'self',
            'codes' => [['code' => $registration->code, 'track' => null]],
            'noPhoto' => (bool) $registration->no_photos,
            'emailed' => (bool) $registration->email,
        ]);
    }

    public function storeFamily(Request $request, FamilyRegistrar $registrar): RedirectResponse
    {
        $kiosk = $this->kiosk($request);
        // The door version of the family form: the parent is here (so they accompany), signs today, and is the
        // emergency contact unless they name someone else. The track follows from the age.
        $parent = trim($request->input('parent_first_name').' '.$request->input('parent_last_name'));
        $request->merge([
            'parent_accompanies' => 'yes',
            'signed_on' => FamilyController::options()['today'],
            'emergency_name' => filled($request->input('emergency_name')) ? $request->input('emergency_name') : $parent,
            'emergency_phone' => filled($request->input('emergency_phone')) ? $request->input('emergency_phone') : $request->input('parent_phone'),
            'children' => collect((array) $request->input('children', []))->map(function ($c) {
                $c = (array) $c;
                $age = is_numeric($c['age'] ?? null) ? (int) $c['age'] : null;

                return ['name' => $c['name'] ?? null, 'age' => $age, 'needs' => $c['needs'] ?? null,
                    'track' => $age !== null && $age >= 5 && $age <= 17 ? Household::trackFor($age) : null];
            })->values()->all(),
        ]);
        [$rules, $messages] = FamilyRegistrar::rules($request, false);
        $messages['emergency_phone.required'] = 'Add a phone number for emergencies.';
        $household = $registrar->register($request->validate($rules, $messages), null, 'kiosk');
        $this->counted($kiosk, $household->code, $household->children->count());

        return redirect()->route('kiosk')->with('kiosk_done', [
            'kind' => 'family',
            'family' => $household->code,
            'codes' => $household->children->map(fn ($c) => ['code' => $c->code, 'track' => Household::TRACKS[$c->age_track]])->all(),
            'noPhoto' => $household->media_consent === 'opt_out',
            'emailed' => (bool) $household->parent_email,
        ]);
    }

    private function kiosk(Request $request): Kiosk
    {
        $kiosk = Kiosk::fromRequest($request);
        abort_unless($kiosk, 403, 'This kiosk is not started, or an organiser stopped it.');

        return $kiosk;
    }

    private function counted(Kiosk $kiosk, string $code, int $people = 1): void
    {
        $kiosk->increment('people', $people);
        Audit::record('kiosk.registered', $code, ['kiosk' => $kiosk->name, 'people' => $people]);
    }
}
