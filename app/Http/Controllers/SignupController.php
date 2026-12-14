<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Organisation;
use App\Models\User;
use App\Services\EventBuilder;
use App\Services\EventTemplates;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An organisation signs itself up (ROADMAP-V5 Part C, DECISIONS 131): its name, and the first organiser's login. It
 * starts on the free Starter plan with a first event as a draft, from the School innovation day template, and the
 * organiser confirms their email before anything opens. On the Hatua site only (config hatua.signup).
 */
class SignupController extends Controller
{
    public const FIRST_TEMPLATE = 'school_day';

    private const RESERVED = ['www', 'admin', 'api', 'app', 'mail', 'hatua', 'start', 'billing', 'status', 'help'];

    public function show(): Response
    {
        abort_unless(config('hatua.signup'), 404);

        return Inertia::render('Auth/Signup', [
            'plan' => collect(config('hatua.plans'))->firstWhere('id', 'starter'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(config('hatua.signup'), 404);
        if (filled($request->input('website'))) {
            return redirect('/start'); // a field people never see: a bot filled it in
        }
        $data = $request->validate([
            'organisation' => ['required', 'string', 'min:2', 'max:120'],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
            'terms' => ['accepted'],
        ], [
            'organisation.required' => 'Give your school or organisation’s name.',
            'name.required' => 'Give your own name: it is on your login.',
            'terms.accepted' => 'Agree to the terms and the privacy policy to go on.',
        ]);
        $email = strtolower(trim($data['email']));
        if (User::query()->where('email', $email)->exists()) {
            return back()->withErrors(['email' => 'There is a login with this email already. Sign in instead, or use another address.'])->onlyInput('organisation', 'name', 'email');
        }

        [$user, $event] = DB::transaction(function () use ($data, $email) {
            $name = trim(preg_replace('/\s+/', ' ', $data['organisation']));
            $org = Organisation::create(['name' => $name, 'slug' => self::freeSlug(Str::slug($name) ?: 'organisation', 'organisations'), 'plan' => 'starter']);
            $date = now()->addMonths(2)->startOfWeek()->addDays(5); // a Saturday about two months out: changed on Event basics
            $event = EventBuilder::create($org, [
                'name' => "{$name} hackathon",
                'slug' => self::freeSlug(Str::slug($name).'-hackathon', 'events'),
                'date' => $date->toDateString(), 'start_time' => '09:00', 'end_time' => '15:00',
                'online' => false, 'venue' => 'To be confirmed', 'part_of' => '', 'audience' => 'school',
                'participants' => 60, 'teams' => 10, 'contact_email' => $email, 'contact_phone' => '',
            ], EventTemplates::settings(self::FIRST_TEMPLATE));
            $user = new User(['name' => trim($data['name']), 'email' => $email]);
            $user->forceFill(['password' => $data['password']])->save();
            $user->giveRole('organiser', $event);

            return [$user, $event];
        });

        Auth::login($user);
        $request->session()->regenerate();
        Event::choose($event);
        Audit::record('organisation.signed_up', $event->organisation->slug, ['plan' => 'starter']);
        // After the email check, the first event's basics.
        $request->session()->put('url.intended', route('admin.events.basics'));

        return redirect()->route('verification.notice');
    }

    /** A slug no row uses yet: the name, then -2, -3… */
    private static function freeSlug(string $base, string $table): string
    {
        $base = trim(substr($base, 0, 50), '-') ?: 'event';
        $slug = $base;
        // An organisation's slug is also its address on the Hatua site (DECISIONS 124): never one of the site's own.
        $taken = fn ($s) => ($table === 'organisations' && in_array($s, self::RESERVED, true)) || DB::table($table)->where('slug', $s)->exists();
        for ($n = 2; $taken($slug); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
