<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Guardian;
use App\Models\Household;
use App\Models\Registration;
use App\Support\Audit;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Toto Tech Festival family form (DECISIONS 103): organisers type in the signed paper form, one per
 * household. Each child becomes a teen registration with a T- code, confirmed (the paper form is the
 * parent's consent) and carrying the family's photo choice. Organisers see codes; only the Safeguarding
 * Lead sees names and contacts. Nobody is emailed or texted.
 */
class FamilyController extends Controller
{
    public const MAX_CHILDREN = 8;

    public function index(): Response
    {
        $event = Event::current();
        $canSee = Gate::allows('see-names');
        $households = Household::query()->where('event_id', $event->id)->with('children')->latest('id')->get();

        return Inertia::render('Admin/Families', [
            'canSeeNames' => $canSee,
            'added' => session('family'),
            'summary' => [
                'families' => $households->count(),
                'children' => $households->sum(fn ($h) => $h->children->count()),
                'noPhoto' => $households->where('media_consent', 'opt_out')->sum(fn ($h) => $h->children->count()),
                'tracks' => collect(array_keys(Household::TRACKS))->mapWithKeys(fn ($t) => [$t => $households->sum(fn ($h) => $h->children->where('age_track', $t)->count())]),
            ],
            'rows' => $households->map(fn (Household $h) => [
                'id' => $h->id,
                'code' => $h->code,
                'children' => $h->children->map(fn ($c) => $c->code.' ('.$c->age.')')->implode(', '),
                'tracks' => $h->children->pluck('age_track')->countBy()->map(fn ($n, $t) => "{$n} × {$t}")->values()->implode(', '),
                'media' => $h->media_consent,
                'accompanied' => $h->parent_accompanies ? 'Parent' : 'Other adult',
                'partner' => $h->mobilising_partner ?: '—',
                'residence' => $h->residence,
                'entered' => $h->created_at->timezone('Africa/Nairobi')->format('j M, H:i'),
                // Names and contacts only for the Safeguarding Lead.
                'parent' => $canSee ? $h->parentName().' · '.$h->parent_phone : null,
                'names' => $canSee ? $h->children->map(fn ($c) => $c->code.': '.$c->child_name.($c->access_needs ? ' ('.$c->access_needs.')' : ''))->implode('; ') : null,
                'contacts' => $canSee ? collect([
                    'Emergency: '.$h->emergency_name.' · '.$h->emergency_phone,
                    $h->parent_accompanies ? null : 'Comes with: '.$h->companion_name.' ('.$h->companion_relationship.') · '.$h->companion_phone.($h->companion_id_number ? ' · ID '.$h->companion_id_number : ''),
                ])->filter()->implode('; ') : null,
            ]),
            'options' => [
                'relationships' => collect(Household::RELATIONSHIPS)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
                'tracks' => collect(Household::TRACKS)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
                'maxChildren' => self::MAX_CHILDREN,
                'today' => now('Africa/Nairobi')->toDateString(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $event = Event::current();
        $phone = function ($attr, $value, $fail) {
            if ($value !== null && $value !== '' && ! self::phone($value)) {
                $fail('Enter a phone number, for example 0712 345 678 or +254 712 345 678.');
            }
        };
        $companion = fn () => $request->input('parent_accompanies') === 'no';
        $data = $request->validate([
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
            'children.*.age' => ['required', 'integer', 'between:5,17'],
            'children.*.track' => ['required', Rule::in(array_keys(Household::TRACKS)), function ($attr, $value, $fail) use ($request) {
                $age = (int) $request->input(str_replace('.track', '.age', $attr));
                if ($age >= 5 && $age <= 17 && $value !== Household::trackFor($age)) {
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
            'mobilised_by' => ['nullable', 'string', 'max:120'],
            'media_marker_issued' => ['boolean'],
            'checkin_initials' => ['nullable', 'string', 'max:20'],
        ], [
            'children.required' => 'Add at least one child.',
            'children.*.name.required' => 'Type the child’s full name.',
            'children.*.age.required' => 'Type the child’s age.',
            'children.*.age.between' => 'Children must be 5 to 17.',
            'children.*.track.required' => 'Choose the age track.',
            'relationship_other.required_if' => 'Say how they are related to the child.',
            'companion_name.required' => 'Name the adult or older sibling who comes instead.',
            'companion_phone.required' => 'Add the accompanying person’s phone number.',
            'companion_relationship.required' => 'Say how they are related to the child.',
            'media_consent.required' => 'Tick option A or option B, as on the paper form.',
            'participation_ack.accepted' => 'The parent ticked participation consent on the paper form. Tick it here too.',
            'safeguarding_ack.accepted' => 'The parent ticked safeguarding and accompaniment on the paper form. Tick it here too.',
            'privacy_ack.accepted' => 'The parent ticked privacy and accuracy on the paper form. Tick it here too.',
            'signed_name.required' => 'Type the name the parent signed under.',
        ]);

        $household = DB::transaction(function () use ($event, $data, $request) {
            $household = Household::create([
                'event_id' => $event->id,
                'code' => Household::nextCode($event->id),
                'parent_first_name' => trim($data['parent_first_name']),
                'parent_last_name' => trim($data['parent_last_name']),
                'parent_phone' => self::phone($data['parent_phone']),
                'parent_email' => $data['parent_email'] ?? null,
                'relationship' => $data['relationship'],
                'relationship_other' => $data['relationship'] === 'other' ? ($data['relationship_other'] ?? null) : null,
                'residence' => trim($data['residence']),
                'mobilising_partner' => $data['mobilising_partner'] ?? null,
                'emergency_name' => trim($data['emergency_name']),
                'emergency_phone' => self::phone($data['emergency_phone']),
                'parent_accompanies' => $data['parent_accompanies'] === 'yes',
                'companion_name' => $data['parent_accompanies'] === 'no' ? $data['companion_name'] : null,
                'companion_phone' => $data['parent_accompanies'] === 'no' ? self::phone($data['companion_phone']) : null,
                'companion_relationship' => $data['parent_accompanies'] === 'no' ? $data['companion_relationship'] : null,
                'companion_id_number' => $data['parent_accompanies'] === 'no' ? ($data['companion_id_number'] ?? null) : null,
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
                'entered_by' => $request->user()->id,
            ]);
            foreach ($data['children'] as $child) {
                $name = trim(preg_replace('/\s+/', ' ', $child['name']));
                $registration = new Registration([
                    'event_id' => $event->id,
                    'role' => 'teen',
                    'status' => 'confirmed', // the signed paper form is the parent's consent
                    'code' => Registration::nextCode($event->id, 'teen'),
                    'first_name' => mb_substr(strtok($name, ' ') ?: $name, 0, 60),
                    'child_name' => $name,
                    'age' => (int) $child['age'],
                    'age_track' => $child['track'],
                    'county' => mb_substr($household->residence, 0, 64),
                    'joining_mode' => 'in_person',
                    'access_needs' => $child['needs'] ?? null,
                    'household_id' => $household->id,
                ]);
                $registration->issuePass();
                $registration->save();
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

        Audit::record('family.registered', $household->code, ['children' => $household->children->count(), 'media' => $household->media_consent]);
        $codes = $household->children->pluck('code')->all();

        return redirect('/admin/families')
            ->with('family', ['code' => $household->code, 'codes' => $codes, 'noPhoto' => $household->media_consent === 'opt_out'])
            ->with('success', "Registered {$household->code}: ".implode(', ', $codes).'. Write these codes on the paper form.');
    }

    /** A Kenyan mobile as +254…, or another country's number in +… form. */
    private static function phone(?string $value): ?string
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
