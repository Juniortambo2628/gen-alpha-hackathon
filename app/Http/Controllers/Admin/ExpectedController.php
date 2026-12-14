<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Http\Controllers\ConsentPathsController;
use App\Models\ConsentGrant;
use App\Models\ExpectedChild;
use App\Models\Household;
use App\Services\ConsentPaths;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pre-registered children (DECISIONS 105): names from school lists and partial paper forms, pasted in from a
 * spreadsheet. Organisers see E- codes and initials; a child's full name reaches their screen only when they search
 * for it, to start that child's family form. The Safeguarding Lead sees every name.
 */
class ExpectedController extends Controller
{
    public const MAX_ROWS = 500;

    /** Words a spreadsheet's header row uses, compared after ExpectedChild::key(). */
    private const HEADERS = ['child', 'children', 'childs name', 'child name', 'name', 'names', 'parent', 'guardian', 'parentguardian',
        'parent or guardian', 'parent or teacher', 'teacher', 'contact', 'source'];

    public function index(Request $request): Response
    {
        $event = Event::current();
        $canSee = Gate::allows('see-names');
        $q = ExpectedChild::key($request->string('q')->limit(60, '')->toString());
        $searching = mb_strlen($q) >= 3;
        $all = ExpectedChild::query()->where('event_id', $event->id)->with('registration:id,code')->orderBy('id')->get();
        // A search matches the start of any word of the name, or the whole name typed out.
        $matches = fn (ExpectedChild $e) => $searching && (str_starts_with(ExpectedChild::key($e->child_name), $q)
            || str_contains(' '.ExpectedChild::key($e->child_name), ' '.$q));
        $shown = $searching ? $all->filter($matches)->values() : $all;

        return Inertia::render('Admin/Expected', [
            'canSeeNames' => $canSee,
            'q' => $request->string('q')->limit(60, '')->toString(),
            'searching' => $searching,
            'summary' => [
                'total' => $all->count(),
                'waiting' => $all->whereNull('registration_id')->count(),
                'registered' => $all->whereNotNull('registration_id')->count(),
                'lists' => $all->map(fn ($e) => $e->partner() ?: null)->filter()->unique()->count(),
            ],
            'rows' => $shown->map(function (ExpectedChild $e) use ($canSee, $searching) {
                $named = $canSee || $searching; // only what the organiser searched for, or the Lead
                $waiting = $e->registration_id === null;

                return [
                    'id' => $e->id,
                    'code' => $e->code,
                    'child' => $named ? $e->child_name : ExpectedChild::initials($e->child_name),
                    'contact' => $e->contact_name ? ($named ? $e->contact_name : ExpectedChild::initials($e->contact_name)) : '—',
                    'note' => $e->note ?: '—',
                    'status' => $waiting ? 'Waiting' : 'Registered '.$e->registration?->code,
                    'waiting' => $waiting,
                    // What the family form starts with. Only for a name the organiser searched for, or for the Lead.
                    'prefill' => $named && $waiting ? ['id' => $e->id, 'code' => $e->code, 'name' => $e->child_name, 'partner' => $e->partner(), 'contact' => $e->contact_name] : null,
                ];
            }),
            'options' => FamilyController::options(),
            // School consent (DECISIONS 109): the lists still waiting, and the consents recorded so far.
            'school' => ConsentPaths::schoolOn($event) ? [
                'lists' => $all->whereNull('registration_id')->groupBy(fn (ExpectedChild $e) => self::listName($e))
                    ->map(fn ($rows, $name) => ['value' => $name, 'label' => ($name ?: 'No source').' ('.$rows->count().' waiting)'])->values(),
                'options' => ConsentPathsController::schoolOptions(),
                'grants' => ConsentGrant::query()->where('event_id', $event->id)->withCount('students')->latest('id')->get()
                    ->map(fn (ConsentGrant $g) => [
                        'code' => $g->code,
                        'school' => $g->school,
                        'students' => $g->students_count,
                        'source' => $g->source === 'online' ? 'Online' : 'Desk',
                        'photos' => $g->media_consent === 'opt_in' ? 'Allowed' : 'No photos',
                        'rep' => $canSee ? $g->rep_name.' ('.ConsentGrant::ROLES[$g->rep_role].') · '.$g->rep_phone : null,
                        'entered' => $g->created_at->timezone('Africa/Nairobi')->format('j M, H:i'),
                    ]),
            ] : null,
        ]);
    }

    /** Rows pasted from a spreadsheet: child's name, parent or teacher, source. Rows with no child's name are skipped. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['rows' => ['required', 'string', 'max:60000']], ['rows.required' => 'Paste the rows from the spreadsheet first.']);
        $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', $request->string('rows')->toString()), fn ($l) => trim($l) !== ''));
        if (count($lines) > self::MAX_ROWS) {
            return back()->withErrors(['rows' => 'Paste at most '.self::MAX_ROWS.' rows at a time.']);
        }
        $event = Event::current();
        $known = ExpectedChild::query()->where('event_id', $event->id)->get()
            ->map(fn ($e) => ExpectedChild::key($e->child_name).'|'.ExpectedChild::key($e->contact_name))->flip();
        $added = $noChild = $already = 0;
        $tooLong = [];
        foreach ($lines as $i => $line) {
            $cells = array_map(fn ($c) => trim(preg_replace('/\s+/', ' ', $c)), str_getcsv($line, str_contains($line, "\t") ? "\t" : ','));
            [$child, $contact, $note] = array_pad($cells, 3, '');
            if ($i === 0 && (in_array(ExpectedChild::key($child), self::HEADERS, true) || in_array(ExpectedChild::key($contact), self::HEADERS, true))) {
                continue; // the header row
            }
            if ($child === '') {
                $noChild++;

                continue;
            }
            if (mb_strlen($child) > 100 || mb_strlen($contact) > 100 || mb_strlen($note) > 200) {
                $tooLong[] = $i + 1;

                continue;
            }
            $key = ExpectedChild::key($child).'|'.ExpectedChild::key($contact);
            if (isset($known[$key])) {
                $already++;

                continue;
            }
            $known[$key] = true;
            ExpectedChild::query()->create([
                'event_id' => $event->id,
                'code' => ExpectedChild::nextCode($event->id),
                'child_name' => $child,
                'contact_name' => $contact ?: null,
                'note' => $note ?: null,
                'added_by' => $request->user()->id,
            ]);
            $added++;
        }
        Audit::record('expected.imported', null, ['added' => $added, 'already' => $already, 'no_child' => $noChild]);
        $message = "Added {$added} ".($added === 1 ? 'child' : 'children').' to the pre-registered list.'
            .($already ? " {$already} already on it." : '')
            .($noChild ? " {$noChild} ".($noChild === 1 ? 'row has no child’s name and was' : 'rows have no child’s name and were').' left out.' : '');
        if ($tooLong) {
            return back()->with('success', $message)->withErrors(['rows' => 'Not added, too long: line '.implode(', ', array_slice($tooLong, 0, 10)).'.']);
        }

        return back()->with('success', $message);
    }

    /** The school or list an entry came from: its source note, up to the first ";". */
    private static function listName(ExpectedChild $e): string
    {
        return trim(explode(';', (string) $e->note)[0]);
    }

    /**
     * A school representative's consent, recorded at the desk (DECISIONS 109): for every child still waiting on one
     * of the pasted lists, or for a new list typed in (name and age, one per line). Each child is confirmed with a
     * T- code and a pass, so the door is a scan.
     */
    public function schoolConsent(Request $request, ConsentPaths $paths): RedirectResponse
    {
        abort_unless(ConsentPaths::schoolOn(), 403, 'School consent is switched off on Who may consent.');
        $event = Event::current();
        [$rules, $messages] = ConsentPaths::schoolRules(true);
        $rules += [
            'list' => ['nullable', 'string', 'max:200', 'required_without:students'],
            'students' => ['nullable', 'string', 'max:12000'],
            'track' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(Household::TRACKS))],
        ];
        $messages['list.required_without'] = 'Choose a list from Pre-registered, or type the students in.';
        $data = $request->validate($rules, $messages);

        if (filled($data['students'] ?? null)) {
            $students = ConsentPaths::parseStudents($data['students']);
        } else {
            $students = ExpectedChild::query()->where('event_id', $event->id)->whereNull('registration_id')->orderBy('id')->get()
                ->filter(fn (ExpectedChild $e) => self::listName($e) === $data['list'])
                ->map(fn (ExpectedChild $e) => ['name' => $e->child_name, 'age' => null, 'track' => $data['track'] ?? null, 'expected_id' => $e->id])
                ->values()->all();
            if (! $students) {
                return back()->withErrors(['list' => 'Nobody on that list is still waiting.']);
            }
        }
        $grant = $paths->registerSchool($data, $students, $request->user()->id, 'desk');

        return back()->with('success', "School consent {$grant->code}: {$grant->students->count()} students confirmed, "
            .$grant->students->first()->code.' to '.$grant->students->last()->code.'. Print their pass cards from Check-in.');
    }

    /** Takes a child off the list, for a duplicate or a mistake. Only while still waiting. */
    public function destroy(ExpectedChild $expected): RedirectResponse
    {
        abort_unless($expected->event_id === Event::current()->id && $expected->registration_id === null, 422, 'Only a child still waiting can be taken off.');
        $expected->delete();
        Audit::record('expected.removed', $expected->code);

        return back()->with('success', "{$expected->code} taken off the pre-registered list.");
    }
}
