<?php

namespace App\Http\Controllers;

use App\Messaging\Messenger;
use App\Models\Event;
use App\Models\Guardian;
use App\Models\Registration;
use App\Services\ConsentService;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RegistrationController extends Controller
{
    public function store(Request $request, ConsentService $consent): RedirectResponse
    {
        $event = Event::current();
        abort_unless(config('genalpha.public_signup'), 403, 'Sign-up is with '.Event::current()->organisation->name.', not on this site.');
        $role = $request->input('role');

        if ($role === 'teen') {
            $data = $request->validate([
                'role' => ['required', Rule::in(['teen'])],
                'first_name' => ['required', 'string', 'max:40', 'regex:/^[\pL\'\- ]+$/u', 'not_regex:/\S+\s+\S+\s+\S+/'],
                'age' => ['required', 'integer', 'between:13,17'],
                'county' => ['required', Rule::in($event->setting('counties', []))],
                'joining_mode' => ['required', Rule::in(['in_person', 'county_site'])],
                'kca_rep' => ['required', 'boolean'],
                'access_needs' => ['nullable', 'string', 'max:200'],
                'guardian_name' => ['required', 'string', 'max:80'],
                'guardian_email' => ['required', 'email', 'max:150'],
                'guardian_phone' => ['required', 'string', 'max:20', function ($attr, $value, $fail) {
                    if (! Phone::normaliseKenyan($value)) {
                        $fail('Enter a Kenyan mobile number, for example 0712 345 678.');
                    }
                }],
            ], [
                'first_name.regex' => 'Use letters only for your first name.',
                'first_name.not_regex' => 'Your first name only, please. No surname.',
                'age.between' => 'The hackathon is for teens aged 13 to 17.',
            ]);

            $registration = DB::transaction(function () use ($event, $data) {
                $registration = Registration::create([
                    'event_id' => $event->id,
                    'role' => 'teen',
                    'status' => 'pending_consent',
                    'code' => Registration::nextCode($event->id, 'teen'),
                    'first_name' => trim($data['first_name']),
                    'age' => (int) $data['age'],
                    'county' => $data['county'],
                    'joining_mode' => $data['joining_mode'],
                    'kca_rep' => (bool) $data['kca_rep'],
                    'access_needs' => $data['access_needs'] ?? null,
                ]);
                Guardian::create([
                    'registration_id' => $registration->id,
                    'name' => trim($data['guardian_name']),
                    'phone' => Phone::normaliseKenyan($data['guardian_phone']),
                    'email' => strtolower(trim($data['guardian_email'])),
                ]);

                return $registration;
            });

            $url = $consent->sendLink($registration);
            $request->session()->put('registered', ['id' => $registration->id, 'consent_url' => $url]);

            return redirect()->route('register.sent');
        }

        $data = $request->validate([
            'role' => ['required', Rule::in(Registration::ADULT_ROLES)],
            'full_name' => ['required', 'string', 'max:100'],
            'organisation' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'max:20', function ($attr, $value, $fail) {
                if (! Phone::normaliseKenyan($value) && ! preg_match('/^\+\d{8,15}$/', preg_replace('/[\s-]/', '', $value))) {
                    $fail('Enter a phone number, for example 0712 345 678 or +254 712 345 678.');
                }
            }],
            'briefing_ack' => ['accepted'],
            'conduct_ack' => ['accepted'],
        ], [
            'briefing_ack.accepted' => 'Every adult joins the Day 0 briefing and safeguarding session.',
            'conduct_ack.accepted' => 'Every adult signs the code of conduct for working with children.',
        ]);

        $registration = Registration::create([
            'event_id' => $event->id,
            'role' => $data['role'],
            'status' => 'confirmed',
            'code' => Registration::nextCode($event->id, $data['role']),
            'full_name' => $data['full_name'],
            'organisation' => $data['organisation'] ?? null,
            'email' => $data['email'],
            'phone' => Phone::normaliseKenyan($data['phone']) ?? preg_replace('/[\s-]/', '', $data['phone']),
            'briefing_ack' => true,
            'conduct_ack' => true,
            'cleared' => false,
        ]);
        $registration->issuePass();
        $registration->save();

        $request->session()->put('registered', ['id' => $registration->id]);

        return redirect()->route('register.sent');
    }

    /** "Check your email" screen. Only the browser that just registered can see it. */
    public function sent(Request $request): Response|RedirectResponse
    {
        $info = $request->session()->get('registered');
        $registration = $info ? Registration::with('guardian')->find($info['id']) : null;
        if (! $registration) {
            return redirect()->route('register');
        }

        return Inertia::render('Public/CheckPhone', [
            'code' => $registration->code,
            'role' => $registration->role,
            'roleLabel' => $registration->roleLabel(),
            'channel' => Messenger::channel(),
            'maskedPhone' => $registration->guardian?->maskedPhone(),
            'maskedEmail' => Messenger::maskEmail($registration->guardian?->email),
            'smsBackup' => Messenger::smsBackup() && (bool) $registration->guardian?->phone,
            'consentUrl' => config('genalpha.show_consent_link') ? ($info['consent_url'] ?? null) : null,
            'passUrl' => $registration->isTeen() ? null : route('pass.show', $registration->qr_token),
        ]);
    }
}
