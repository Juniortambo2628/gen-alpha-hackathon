<?php

namespace App\Services;

use App\Messaging\Messenger;
use App\Models\ConsentGrant;
use App\Models\Event;
use App\Models\ExpectedChild;
use App\Models\Household;
use App\Models\Registration;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The two consent paths added after the event (ROADMAP-V5 A1, DECISIONS 109), next to the parent's link and the
 * signed family form:
 *
 * - school: a school representative consents once for a list of their students. Each student becomes a confirmed
 *   registration with a T- code, linked to the grant (S- code). The representative gets the codes by email.
 * - self: a participant at or over the age of majority consents for themselves and is confirmed straight away.
 *
 * Organisers switch each path on or off on the builder's Consent page (consent.school, consent.self, DECISIONS 130),
 * and can add their own words to each consent page (consent.wording.guardian|school|self). The words in force are
 * saved with each consent, as `consent_wording`.
 */
class ConsentPaths
{
    public const MAX_STUDENTS = 80;

    public function __construct(private Messenger $messenger) {}

    public static function schoolOn(?Event $event = null): bool
    {
        return (bool) ($event ?? Event::current())->setting('consent.school', true);
    }

    public static function selfOn(?Event $event = null): bool
    {
        return (bool) ($event ?? Event::current())->setting('consent.self', true);
    }

    public static function ageOfMajority(?Event $event = null): int
    {
        return (int) ($event ?? Event::current())->setting('consent.age_of_majority', 18);
    }

    /** The organisers' own words on a consent page (guardian, school or self), or null when they wrote none. */
    public static function wording(string $path, ?Event $event = null): ?string
    {
        $words = trim((string) ($event ?? Event::current())->setting("consent.wording.$path", ''));

        return $words === '' ? null : $words;
    }

    // ---------------------------------------------------------------- school

    /** @return array{0: array, 1: array} rules and messages for the representative and their statement */
    public static function schoolRules(bool $staff): array
    {
        return [[
            'school' => ['required', 'string', 'max:120'],
            'rep_name' => ['required', 'string', 'max:100'],
            'rep_role' => ['required', Rule::in(array_keys(ConsentGrant::ROLES))],
            'rep_phone' => ['required', 'string', 'max:20', function ($attr, $value, $fail) {
                if (! FamilyRegistrar::phone($value)) {
                    $fail('Enter a phone number, for example 0712 345 678 or +254 712 345 678.');
                }
            }],
            // Online, the codes go to this address, so it is needed; at the desk the organiser hands them over.
            'rep_email' => [$staff ? 'nullable' : 'required', 'email', 'max:150'],
            'media_consent' => ['required', Rule::in(array_keys(Household::MEDIA))],
            'authorised_ack' => ['accepted'],
            'parents_ack' => ['accepted'],
            'safeguarding_ack' => ['accepted'],
            'privacy_ack' => ['accepted'],
            'signed_name' => ['required', 'string', 'max:120'],
            'signed_on' => ['required', 'date', 'before_or_equal:tomorrow'],
            'form_ref' => ['nullable', 'string', 'max:40'],
        ], [
            'rep_email.required' => 'Add your email address: the students’ codes are sent there.',
            'media_consent.required' => 'Choose whether photos of these students are allowed.',
            'authorised_ack.accepted' => 'Confirm that you are authorised to consent for these students.',
            'parents_ack.accepted' => 'Confirm that the school has told the students’ parents or guardians.',
            'safeguarding_ack.accepted' => 'Confirm that a school adult accompanies the students on the day.',
            'privacy_ack.accepted' => 'Confirm the privacy statement.',
            'signed_name.required' => $staff ? 'Type the name the representative signed under.' : 'Type your full name as a signature.',
        ]];
    }

    /**
     * Reads the student list, one student per line: name, then age (comma or tab between). Age is needed unless
     * `$ageOptional` (a school list converted at the desk, where the list has no ages).
     *
     * @return list<array{name: string, age: ?int, track: ?string}>
     */
    public static function parseStudents(string $text, bool $ageOptional = false): array
    {
        $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', $text), fn ($l) => trim($l) !== ''));
        if (! $lines) {
            throw ValidationException::withMessages(['students' => 'Add at least one student: their name and age, one per line.']);
        }
        if (count($lines) > self::MAX_STUDENTS) {
            throw ValidationException::withMessages(['students' => 'Add at most '.self::MAX_STUDENTS.' students at a time.']);
        }
        $majority = self::ageOfMajority();
        $out = [];
        $bad = [];
        foreach ($lines as $i => $line) {
            $cells = array_map(fn ($c) => trim(preg_replace('/\s+/', ' ', $c)), str_getcsv($line, str_contains($line, "\t") ? "\t" : ','));
            $name = $cells[0] ?? '';
            $age = $cells[1] ?? '';
            if ($i === 0 && in_array(ExpectedChild::key($name), ['name', 'student', 'students', 'student name', 'full name'], true)) {
                continue; // a header row
            }
            if ($name === '' && $age === '' && preg_match('/^(.+?)\s+(\d{1,2})$/u', trim($line), $m)) {
                [$name, $age] = [trim($m[1]), $m[2]];
            } elseif ($age === '' && preg_match('/^(.+?)\s+(\d{1,2})$/u', $name, $m)) {
                [$name, $age] = [trim($m[1]), $m[2]]; // "Zawadi Example 14"
            }
            $validAge = ctype_digit($age) && (int) $age >= 5 && (int) $age < $majority;
            if ($name === '' || mb_strlen($name) > 100 || ($age !== '' && ! $validAge) || ($age === '' && ! $ageOptional)) {
                $bad[] = $i + 1;

                continue;
            }
            $out[] = ['name' => $name, 'age' => $age === '' ? null : (int) $age, 'track' => $age === '' ? null : Household::trackFor((int) $age)];
        }
        if ($bad) {
            throw ValidationException::withMessages(['students' => 'Check line '.implode(', ', array_slice($bad, 0, 10))
                .': each line needs the student’s name'.($ageOptional ? '' : ' and age').", and ages are 5 to ".($majority - 1).'. Adults register for themselves.']);
        }

        return $out;
    }

    /**
     * Saves a school representative's consent and confirms every student on it.
     *
     * @param  list<array{name: string, age: ?int, track: ?string, expected_id?: int}>  $students
     */
    public function registerSchool(array $data, array $students, ?int $enteredBy, string $source): ConsentGrant
    {
        $event = Event::current();
        abort_unless(self::schoolOn($event), 403, 'School consent is switched off for this event.');

        $grant = DB::transaction(function () use ($event, $data, $students, $enteredBy, $source) {
            $grant = ConsentGrant::create([
                'event_id' => $event->id,
                'code' => ConsentGrant::nextCode($event->id),
                'source' => $source,
                'school' => trim($data['school']),
                'rep_name' => trim($data['rep_name']),
                'rep_role' => $data['rep_role'],
                'rep_phone' => FamilyRegistrar::phone($data['rep_phone']),
                'rep_email' => ($data['rep_email'] ?? null) ? strtolower(trim($data['rep_email'])) : null,
                'media_consent' => $data['media_consent'],
                'signed_name' => trim($data['signed_name']),
                'signed_on' => $data['signed_on'],
                'form_ref' => ($data['form_ref'] ?? null) ?: null,
                'entered_by' => $enteredBy,
                'consent_wording' => self::wording('school', $event),
            ]);
            foreach ($students as $student) {
                $name = trim(preg_replace('/\s+/', ' ', $student['name']));
                $registration = new Registration([
                    'event_id' => $event->id,
                    'role' => 'teen',
                    'status' => 'confirmed', // the school representative's consent
                    'consent_basis' => 'school',
                    'consent_grant_id' => $grant->id,
                    'consent_ref' => $grant->form_ref,
                    'no_photos' => $grant->media_consent === 'opt_out',
                    'code' => Registration::nextCode($event->id, 'teen'),
                    'first_name' => mb_substr(strtok($name, ' ') ?: $name, 0, 60),
                    'child_name' => $name,
                    'age' => $student['age'],
                    'age_track' => $student['track'],
                    'organisation' => mb_substr($grant->school, 0, 120),
                    'joining_mode' => 'in_person',
                ]);
                $registration->issuePass();
                $registration->save();
                if ($source === 'desk' && ($student['expected_id'] ?? null)) {
                    $linked = ExpectedChild::query()->whereKey($student['expected_id'])->where('event_id', $event->id)
                        ->whereNull('registration_id')->update(['registration_id' => $registration->id]);
                    abort_unless($linked === 1, 409, 'A child on that list was registered a moment ago. Reload the page.');
                }
            }

            return $grant->load('students');
        });

        Audit::record('consent.school', $grant->code, ['students' => $grant->students->count(), 'media' => $grant->media_consent, 'source' => $source]);
        $this->emailSchool($grant);

        return $grant;
    }

    /** The codes, with each student's initials so the school can match them up. Never full names. */
    private function emailSchool(ConsentGrant $grant): void
    {
        if (! $grant->rep_email || RateLimiter::tooManyAttempts($key = 'school-mail:'.sha1($grant->rep_email), 3)) {
            return;
        }
        RateLimiter::hit($key, 3600);
        $name = Event::current()->setting('name');
        $codes = $grant->students->map(fn ($r) => "- {$r->code}: ".ExpectedChild::initials($r->child_name).($r->age ? ", {$r->age}" : ''))->implode("\n");
        $body = "Thank you. Your consent for {$grant->students->count()} students is recorded for {$name} (reference {$grant->code}).\n\n"
            ."Codes, in the order you listed the students (initials only):\n{$codes}\n\n"
            .'Photos: '.($grant->media_consent === 'opt_in' ? 'allowed.' : 'not allowed. Each student gets a No-Photo wristband at check-in.')."\n"
            .'Give each student their code. At the door, a code is all they need: check-in takes seconds.'
            ."\n\nTo change or withdraw consent for a student, reply to this email.";
        try {
            $this->messenger->send($grant->rep_email, null, "{$name}: school consent {$grant->code}", $body, 'school_consent', $grant->students->first()?->id);
        } catch (\Throwable $e) {
            Log::warning('School consent email did not send', ['grant' => $grant->code, 'error' => class_basename($e)]);
        }
    }

    // ---------------------------------------------------------------- self

    /** @return array{0: array, 1: array} */
    /** `$emailRequired` is false at a walk-in kiosk (DECISIONS 116): the code is on the screen, and a pass can be resent. */
    public static function selfRules(bool $emailRequired = true): array
    {
        $majority = self::ageOfMajority();

        return [[
            'full_name' => ['required', 'string', 'max:100'],
            'age' => ['required', 'integer', 'between:'.$majority.',99'],
            'email' => [$emailRequired ? 'required' : 'nullable', 'email', 'max:150'],
            'phone' => ['required', 'string', 'max:20', function ($attr, $value, $fail) {
                if (! FamilyRegistrar::phone($value)) {
                    $fail('Enter a phone number, for example 0712 345 678 or +254 712 345 678.');
                }
            }],
            'organisation' => ['nullable', 'string', 'max:120'],
            'access_needs' => ['nullable', 'string', 'max:200'],
            'media_consent' => ['required', Rule::in(array_keys(Household::MEDIA))],
            'participation_ack' => ['accepted'],
            'conduct_ack' => ['accepted'],
            'privacy_ack' => ['accepted'],
        ], [
            'age.between' => "This form is for participants aged {$majority} or over. Younger participants are registered by a parent or their school.",
            'media_consent.required' => 'Choose whether photos of you are allowed.',
            'participation_ack.accepted' => 'Confirm that you agree to take part.',
            'conduct_ack.accepted' => 'Agree to the code of conduct.',
            'privacy_ack.accepted' => 'Confirm the privacy statement.',
        ]];
    }

    public function registerSelf(array $data, string $source): Registration
    {
        $event = Event::current();
        abort_unless(self::selfOn($event), 403, 'Adult self-registration is switched off for this event.');
        $name = trim(preg_replace('/\s+/', ' ', $data['full_name']));
        $registration = new Registration([
            'event_id' => $event->id,
            'role' => 'teen', // a participant: the hackathon's teams are made of "teen" registrations
            'status' => 'confirmed',
            'consent_basis' => 'self',
            'no_photos' => $data['media_consent'] === 'opt_out',
            'code' => Registration::nextCode($event->id, 'teen'),
            'first_name' => mb_substr(strtok($name, ' ') ?: $name, 0, 60),
            'child_name' => $name,
            'age' => (int) $data['age'],
            'age_track' => Registration::ADULT_TRACK,
            'email' => ($data['email'] ?? null) ? strtolower(trim($data['email'])) : null,
            'phone' => FamilyRegistrar::phone($data['phone']),
            'organisation' => ($data['organisation'] ?? null) ?: null,
            'access_needs' => ($data['access_needs'] ?? null) ?: null,
            'conduct_ack' => true,
            'joining_mode' => 'in_person',
            'consent_wording' => self::wording('self', $event),
        ]);
        $registration->issuePass();
        $registration->save();
        Audit::record('consent.self', $registration->code, ['source' => $source]);
        $this->emailSelf($registration);

        return $registration;
    }

    private function emailSelf(Registration $r): void
    {
        if (! $r->email) {
            return;
        }
        if (RateLimiter::tooManyAttempts($key = 'self-mail:'.sha1($r->email), 3)) {
            return;
        }
        RateLimiter::hit($key, 3600);
        $name = Event::current()->setting('name');
        $body = "You are registered for {$name}. Your code is {$r->code}.\n\n"
            .'Your pass (show it at the door): '.route('pass.show', $r->qr_token)."\n\n"
            .'If you did not fill in this form, reply to this email and we will delete it.';
        try {
            $this->messenger->send($r->email, null, "{$name}: your code {$r->code}", $body, 'self_registration', $r->id);
        } catch (\Throwable $e) {
            Log::warning('Self registration email did not send', ['code' => $r->code, 'error' => class_basename($e)]);
        }
    }
}
