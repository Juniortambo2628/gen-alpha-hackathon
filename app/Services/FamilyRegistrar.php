<?php

namespace App\Services;

use App\Messaging\Messenger;
use App\Models\Event;
use App\Models\ExpectedChild;
use App\Models\Guardian;
use App\Models\Household;
use App\Models\Registration;
use App\Support\Audit;
use App\Support\OrgProfile;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/**
 * The Toto Tech Festival family form (DECISIONS 103, 104): the rules and the save, shared by the organisers'
 * dialog and the public page. Each child becomes a confirmed teen registration with a T- code; the family gets an
 * F- code. When the parent gave an email, they get one confirmation with the codes (no names in it).
 */
class FamilyRegistrar
{
    public const MAX_CHILDREN = 8;

    public function __construct(private Messenger $messenger) {}

    /** @return array{0: array, 1: array} rules and messages */
    public static function rules(Request $request, bool $staff): array
    {
        $phone = function ($attr, $value, $fail) {
            if ($value !== null && $value !== '' && ! self::phone($value)) {
                $fail('Enter a phone number, for example 0712 345 678 or +254 712 345 678.');
            }
        };
        [$min, $max] = Event::current()->childAges();
        $max = max($min, min($max, 17));
        $companion = fn () => $request->input('parent_accompanies') === 'no';
        $rules = [
            'parent_first_name' => ['required', 'string', 'max:60'],
            'parent_last_name' => ['required', 'string', 'max:60'],
            'parent_phone' => ['required', 'string', 'max:20', $phone],
            'parent_email' => ['nullable', 'email', 'max:150'],
            'relationship' => ['required', Rule::in(array_keys(Household::RELATIONSHIPS))],
            'relationship_other' => ['nullable', 'required_if:relationship,other', 'string', 'max:60'],
            'residence' => ['required', 'string', 'max:80'],
            'mobilising_partner' => ['nullable', 'string', 'max:120'],
            'emergency_name' => ['required', 'string', 'max:100'],
            'emergency_phone' => ['required', 'string', 'max:20', $phone],
            'children' => ['required', 'array', 'min:1', 'max:'.self::MAX_CHILDREN],
            'children.*.name' => ['required', 'string', 'max:100'],
            'children.*.age' => ['required', 'integer', "between:{$min},{$max}"],
            'children.*.track' => ['required', Rule::in(array_keys(Household::tracksFor(Event::current()))), function ($attr, $value, $fail) use ($request, $min, $max) {
                $age = (int) $request->input(str_replace('.track', '.age', $attr));
                if ($age >= $min && $age <= $max && $value !== Household::trackFor($age)) {
                    $fail('The track must match the age: '.Household::TRACKS[Household::trackFor($age)].'.');
                }
            }],
            'children.*.needs' => ['nullable', 'string', 'max:300'],
            'parent_accompanies' => ['required', 'in:yes,no'],
            'companion_name' => [Rule::requiredIf($companion), 'nullable', 'string', 'max:100'],
            'companion_phone' => [Rule::requiredIf($companion), 'nullable', 'string', 'max:20', $phone],
            'companion_relationship' => [Rule::requiredIf($companion), 'nullable', 'string', 'max:60'],
            'companion_id_number' => ['nullable', 'string', 'max:30'],
            'media_consent' => ['required', Rule::in(array_keys(Household::MEDIA))],
            'participation_ack' => ['accepted'],
            'safeguarding_ack' => ['accepted'],
            'privacy_ack' => ['accepted'],
            'signed_name' => ['required', 'string', 'max:120'],
            'signed_on' => ['required', 'date', 'before_or_equal:tomorrow'],
            'teen_assent' => ['boolean'],
        ];
        if ($staff) {
            $rules += [
                // A child started from the pre-registered list (DECISIONS 105): still waiting, and only once per form.
                'children.*.expected_id' => ['nullable', 'integer', 'distinct', Rule::exists('expected_children', 'id')
                    ->where('event_id', Event::current()->id)->whereNull('registration_id')],
                'mobilised_by' => ['nullable', 'string', 'max:120'],
                'media_marker_issued' => ['boolean'],
                'checkin_initials' => ['nullable', 'string', 'max:20'],
            ];
        }

        return [$rules, [
            'children.required' => 'Add at least one child.',
            'children.*.name.required' => 'Type the child’s full name.',
            'children.*.age.required' => 'Type the child’s age.',
            'children.*.age.between' => "Children must be {$min} to {$max}.",
            'children.*.track.required' => 'Choose the age track.',
            'children.*.expected_id.exists' => 'This child on the pre-registered list is already registered. Close this form and search again.',
            'children.*.expected_id.distinct' => 'The same pre-registered child is on this form twice.',
            'relationship_other.required_if' => 'Say how they are related to the child.',
            'companion_name.required' => 'Name the adult or older sibling who comes instead.',
            'companion_phone.required' => 'Add the accompanying person’s phone number.',
            'companion_relationship.required' => 'Say how they are related to the child.',
            'media_consent.required' => 'Choose option A or option B.',
            'participation_ack.accepted' => 'The parent or guardian must agree to participation.',
            'safeguarding_ack.accepted' => 'The parent or guardian must agree to safeguarding and accompaniment.',
            'privacy_ack.accepted' => 'The parent or guardian must confirm privacy and accuracy.',
            'signed_name.required' => $staff ? 'Type the name the parent signed under.' : 'Type the parent or guardian’s full name as a signature.',
        ]];
    }

    /** Saves one family form. `$source` is desk (an organiser typed in the paper form) or online (the public page). */
    public function register(array $data, ?int $enteredBy, string $source): Household
    {
        $event = Event::current();
        $companion = $data['parent_accompanies'] === 'no';
        $household = DB::transaction(function () use ($event, $data, $enteredBy, $source, $companion) {
            $household = Household::create([
                'event_id' => $event->id,
                'source' => $source,
                'parent_first_name' => trim($data['parent_first_name']),
                'parent_last_name' => trim($data['parent_last_name']),
                'parent_phone' => self::phone($data['parent_phone']),
                'parent_email' => ($data['parent_email'] ?? null) ? strtolower(trim($data['parent_email'])) : null,
                'relationship' => $data['relationship'],
                'relationship_other' => $data['relationship'] === 'other' ? ($data['relationship_other'] ?? null) : null,
                'residence' => trim($data['residence']),
                'mobilising_partner' => $data['mobilising_partner'] ?? null,
                'emergency_name' => trim($data['emergency_name']),
                'emergency_phone' => self::phone($data['emergency_phone']),
                'parent_accompanies' => ! $companion,
                'companion_name' => $companion ? $data['companion_name'] : null,
                'companion_phone' => $companion ? self::phone($data['companion_phone']) : null,
                'companion_relationship' => $companion ? $data['companion_relationship'] : null,
                'companion_id_number' => $companion ? ($data['companion_id_number'] ?? null) : null,
                'media_consent' => $data['media_consent'],
                'participation_ack' => true,
                'safeguarding_ack' => true,
                'privacy_ack' => true,
                'signed_name' => trim($data['signed_name']),
                'signed_on' => $data['signed_on'],
                'teen_assent' => (bool) ($data['teen_assent'] ?? false),
                'mobilised_by' => $data['mobilised_by'] ?? null,
                'media_marker_issued' => (bool) ($data['media_marker_issued'] ?? false),
                'checkin_initials' => $data['checkin_initials'] ?? null,
                'entered_by' => $enteredBy,
            ]);
            foreach ($data['children'] as $child) {
                $name = trim(preg_replace('/\s+/', ' ', $child['name']));
                $registration = new Registration([
                    'event_id' => $event->id,
                    'role' => 'teen',
                    'status' => 'confirmed', // the signed form is the parent's consent
                    'first_name' => mb_substr(strtok($name, ' ') ?: $name, 0, 60),
                    'child_name' => $name,
                    'age' => (int) $child['age'],
                    'age_track' => $child['track'],
                    'county' => mb_substr($household->residence, 0, 64),
                    'joining_mode' => 'in_person',
                    'access_needs' => ($child['needs'] ?? null) ?: null,
                    'household_id' => $household->id,
                ]);
                $registration->issuePass();
                $registration->save();
                // Only an organiser's form may close an entry on the pre-registered list (DECISIONS 105).
                if ($source === 'desk' && ($child['expected_id'] ?? null)) {
                    $linked = ExpectedChild::query()->whereKey($child['expected_id'])->where('event_id', $event->id)
                        ->whereNull('registration_id')->update(['registration_id' => $registration->id]);
                    abort_unless($linked === 1, 409, 'That child on the pre-registered list was registered a moment ago. Reload the page.');
                }
                Guardian::create([
                    'registration_id' => $registration->id,
                    'name' => $household->parentName(),
                    'phone' => $household->parent_phone,
                    'email' => $household->parent_email,
                    'consent_status' => 'given',
                    'consent_at' => now(),
                    'photo_preference' => $household->media_consent === 'opt_in' ? 'ok' : 'no_photos',
                ]);
            }

            return $household->load('children');
        });

        Audit::record('family.registered', $household->code, ['children' => $household->children->count(), 'media' => $household->media_consent, 'source' => $source]);
        $this->confirm($household);

        return $household;
    }

    /** One email to the parent, when they gave an address: codes only, never names. Never stops the save. */
    private function confirm(Household $household): void
    {
        if (! $household->parent_email) {
            return;
        }
        // At most 3 confirmations an hour to one address, so the public form cannot be used to flood someone.
        if (RateLimiter::tooManyAttempts($key = 'family-mail:'.sha1($household->parent_email), 3)) {
            Log::info('Family confirmation skipped: too many for one address', ['household' => $household->code]);

            return;
        }
        RateLimiter::hit($key, 3600);
        $event = Event::current();
        $name = $event->setting('name');
        $festival = OrgProfile::festival($event->organisation) ? "the Toto Tech Festival ({$name})" : $name;
        $codes = $household->children->map(fn ($c) => "- {$c->code}, ".Household::TRACKS[$c->age_track])->implode("\n");
        $body = "Thank you. Your family is registered for {$festival}.\n\n"
            ."Family code: {$household->code}\nChildren:\n{$codes}\n\n"
            .'Photos: '.($household->media_consent === 'opt_in' ? 'you opted in (option A).' : 'you opted out (option B). Each child gets a No-Photo wristband at check-in.')."\n"
            .'Bring these codes and a valid ID to the check-in desk. Children stay with their registered accompanying adult throughout and are released only to them.'
            ."\n\nTo change or withdraw consent, reply to this email or contact the organisers."
            ."\nIf you did not fill in this form, reply to this email and we will delete it.";
        try {
            $this->messenger->send($household->parent_email, null, "{$name}: family registration {$household->code}", $body, 'family_confirmation', $household->children->first()?->id);
        } catch (\Throwable $e) {
            Log::warning('Family confirmation email did not send', ['household' => $household->code, 'error' => class_basename($e)]);
        }
    }

    /** A Kenyan mobile as +254…, or another country's number in +… form. */
    public static function phone(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($kenyan = Phone::normaliseKenyan($value)) {
            return $kenyan;
        }
        $plain = preg_replace('/[\s().-]/', '', $value);

        return preg_match('/^\+\d{8,15}$/', $plain) ? $plain : null;
    }
}
