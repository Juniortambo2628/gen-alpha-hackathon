<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Messaging\Messenger;
use App\Models\AuditLog;
use App\Models\ConsentGrant;
use App\Models\DeckAnswer;
use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\Household;
use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\Team;
use App\Models\TeamDevice;
use App\Models\User;
use App\Services\BackupService;
use App\Services\CertificateService;
use App\Services\ConsentService;
use App\Services\Feedback;
use App\Services\HandoverReport;
use App\Services\Judging;
use App\Services\PersonErasure;
use App\Services\TeamDraw;
use App\Services\TeamWorkspace;
use App\Services\WallData;
use App\Support\Audit;
use App\Support\Pdf;
use App\Support\WordFilter;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminController extends Controller
{
    public function overview(): Response
    {
        $event = Event::current();
        $regs = $event->registrations()->with('guardian')->get();
        $teens = $regs->where('role', 'teen')->where('status', '!=', 'withdrawn');
        $adults = $regs->whereIn('role', Registration::TEAM_ADULT_ROLES)->where('status', '!=', 'withdrawn');
        $cap = $event->setting('capacity');

        $waiting = $teens->where('status', 'pending_consent')->count();

        return Inertia::render('Admin/Overview', [
            'summary' => [
                'teens' => $teens->count(),
                'teensCap' => $cap['teens'],
                'consented' => $teens->whereIn('status', ['confirmed', 'checked_in'])->count(),
                'waiting' => $waiting,
                'adultsCleared' => $adults->where('cleared', true)->count(),
                'adultsCap' => $cap['adults'],
                'countySites' => $teens->where('joining_mode', 'county_site')->pluck('county')->unique()->count(),
                'checkedIn' => $regs->where('status', 'checked_in')->count(),
            ],
            'rows' => $this->teenRows($teens->sortByDesc('id')->take(8)),
            'seats' => $this->seats($event, $regs),
            'teams' => $event->teams()->count(),
        ]);
    }

    public function registrations(Request $request): Response
    {
        $event = Event::current();
        $role = $request->query('role', 'teen');
        $query = $event->registrations()->with(['guardian', 'team'])->where('role', $role === 'adults' ? '!=' : '=', 'teen');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        $regs = $query->orderBy('code')->get();

        return Inertia::render('Admin/Registrations', [
            'filter' => ['role' => $role, 'status' => $status],
            'counts' => [
                'teen' => $event->registrations()->where('role', 'teen')->count(),
                'adults' => $event->registrations()->where('role', '!=', 'teen')->count(),
            ],
            // The Safeguarding Lead can delete what is still held about somebody.
            'erasable' => Gate::allows('see-names') ? PersonErasure::identifiable()->pluck('id') : [],
            'rows' => $role === 'adults' ? $this->adultRows($regs) : $this->teenRows($regs),
            'consentLink' => $request->session()->get('consent_link'),
        ]);
    }

    public function resend(Registration $registration, ConsentService $consent): RedirectResponse
    {
        abort_unless($registration->isTeen() && $registration->status === 'pending_consent', 422);
        $url = $consent->sendLink($registration);

        return back()->with('success', 'New consent link sent to the parent of '.$registration->code.'.')
            ->with('consent_link', ['code' => $registration->code, 'url' => $url]);
    }

    public function resendAll(ConsentService $consent): RedirectResponse
    {
        $pending = Event::current()->registrations()->with('guardian')->where('role', 'teen')->where('status', 'pending_consent')->get();
        foreach ($pending as $r) {
            $consent->sendLink($r);
        }

        return back()->with('success', 'New consent links are on their way to '.$pending->count().' parents. Messages shows how many are still to go.');
    }

    public function clear(Registration $registration): RedirectResponse
    {
        abort_if($registration->isTeen(), 422);
        $registration->update(['cleared' => ! $registration->cleared]);
        Audit::record('registration.clear', $registration->code, ['cleared' => (bool) $registration->cleared]);

        return back()->with('success', $registration->code.($registration->cleared ? ' is cleared to work with teams.' : ' is no longer cleared.'));
    }

    public function withdraw(Registration $registration): RedirectResponse
    {
        $registration->update(['status' => 'withdrawn', 'team_id' => null, 'qr_token' => null]);
        Audit::record('registration.withdraw', $registration->code);

        return back()->with('success', $registration->code.' withdrawn. Their details are deleted in '.PersonErasure::WITHDRAWN_DAYS.' days.');
    }

    /** Someone asked for their details, or their child's, to be deleted (DECISIONS 137). Safeguarding Lead only. */
    public function erase(Registration $registration, PersonErasure $erasure): RedirectResponse
    {
        $erasure->erase($registration);

        return back()->with('success', 'The details of '.$registration->code.' are deleted. Backups that hold them are gone within '.BackupService::KEEP.' days.');
    }

    public function export(): \Illuminate\Http\Response
    {
        Audit::record('export.registrations', 'registrations CSV');

        return response(HandoverReport::registrationsCsv(), 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.Event::current()->fileName('registrations-codes-only.csv').'"',
        ]);
    }

    public function messages(): Response
    {
        $messages = OutboundMessage::query()->latest()->limit(100)->get();
        $codes = Registration::query()->whereIn('id', $messages->pluck('registration_id')->filter())->pluck('code', 'id');
        $canSee = Gate::allows('see-names');

        return Inertia::render('Admin/Messages', [
            'channel' => Messenger::channel(),
            'live' => Messenger::channel() === 'email' ? ! in_array(config('mail.default'), ['log', 'array'], true) : config('services.sms.driver') === 'africastalking',
            'counts' => OutboundMessage::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'rows' => $messages->map(fn ($m) => [
                'id' => $m->id,
                'code' => $codes[$m->registration_id] ?? null,
                'purpose' => $m->purpose,
                'driver' => $m->driver,
                'status' => $m->status,
                // Why it failed, in one line; addresses in it are masked like the To column.
                'reason' => $m->status === 'failed' && $m->provider_response
                    ? mb_strimwidth(preg_replace_callback('/[^\s<>"\']+@[^\s<>"\']+/', fn ($e) => $canSee ? $e[0] : Messenger::maskEmail($e[0]), $m->provider_response), 0, 240, '…')
                    : null,
                'channel' => $m->driver === 'email' ? 'Email' : 'SMS',
                'to' => $canSee ? $m->to : (str_contains((string) $m->to, '@') ? Messenger::maskEmail($m->to) : '•••'.substr((string) $m->to, -3)),
                // Link text is safe to show organisers for testing the flow; names only for the Safeguarding Lead.
                'body' => $canSee ? $m->body : preg_replace('/^([^:]+: )[^(]+\(/', '$1[name hidden] (', (string) $m->body),
                'at' => $m->created_at->format('D j M, H:i'),
            ]),
        ]);
    }

    /** Day 0 briefing (online, before the event): who booked, and reminders by email. Codes only. */
    public function briefing(): Response
    {
        $event = Event::current();
        $teens = $event->registrations()->with('guardian')->where('role', 'teen')->whereIn('status', ['confirmed', 'checked_in'])->orderBy('code')->get();
        $adults = $event->registrations()->whereIn('role', Registration::ADULT_ROLES)->where('status', '!=', 'withdrawn')->orderBy('code')->get();
        $last = OutboundMessage::query()->where('purpose', 'day0_reminder')->latest()->first();

        return Inertia::render('Admin/Briefing', [
            'label' => $event->setting('day0_briefing_label'),
            'stats' => [
                'booked' => $teens->filter(fn ($r) => $r->guardian?->day0_booked)->count(),
                'teens' => $teens->count(),
                'adults' => $adults->count(),
                'adultsCleared' => $adults->where('cleared', true)->count(),
            ],
            'teens' => $teens->map(fn ($r) => [
                'id' => $r->id, 'code' => $r->code, 'county' => $r->county, 'booked' => (bool) $r->guardian?->day0_booked,
            ])->values(),
            'adults' => $adults->map(fn ($r) => [
                'id' => $r->id, 'code' => $r->code, 'role' => $r->roleLabel(), 'cleared' => $r->cleared,
            ])->values(),
            'lastSent' => $last ? [
                'at' => $last->created_at->format('D j M, H:i'),
                'count' => OutboundMessage::query()->where('purpose', 'day0_reminder')->where('created_at', '>=', $last->created_at->copy()->subMinute())->count(),
            ] : null,
            'prefix' => $event->setting('name').': reminder, Day 0 briefing '.$event->setting('day0_briefing_label').'. ',
        ]);
    }

    public function briefingSend(Request $request, Messenger $messenger): RedirectResponse
    {
        $data = $request->validate([
            'details' => ['required', 'string', 'max:240'],
            'guardians' => ['boolean'],
            'adults' => ['boolean'],
        ], [
            'details.required' => 'Add the time and how to join, for example the meeting link.',
        ]);
        if (empty($data['guardians']) && empty($data['adults'])) {
            return back()->withErrors(['guardians' => 'Choose who gets the reminder.']);
        }

        $event = Event::current();
        $body = $event->setting('name').': reminder, Day 0 briefing '.$event->setting('day0_briefing_label').'. '.trim($data['details']);
        $subject = $event->setting('name').': Day 0 briefing reminder';
        $sent = 0;

        if (! empty($data['guardians'])) {
            $teens = $event->registrations()->with('guardian')->where('role', 'teen')->whereNull('household_id')->whereIn('status', ['confirmed', 'checked_in'])->get();
            foreach ($teens as $r) {
                if ($r->guardian?->day0_booked && $messenger->send($r->guardian->email, $r->guardian->phone, $subject, $body, 'day0_reminder', $r->id)) {
                    $sent++;
                }
            }
        }
        if (! empty($data['adults'])) {
            $adults = $event->registrations()->whereIn('role', Registration::ADULT_ROLES)->where('status', '!=', 'withdrawn')->get();
            foreach ($adults as $r) {
                if ($messenger->send($r->email, $r->phone, $subject, $body, 'day0_reminder', $r->id)) {
                    $sent++;
                }
            }
        }

        return back()->with('success', $sent ? "The reminder is on its way to {$sent} ".($sent === 1 ? 'person' : 'people').'. Messages shows how many are still to go.' : 'Nobody to send to yet.');
    }

    public function checkin(): Response
    {
        $event = Event::current();
        $recent = $event->registrations()->where('status', 'checked_in')->orderByDesc('checked_in_at')->limit(12)->get();

        return Inertia::render('Admin/CheckIn', [
            'recent' => $recent->map(fn ($r) => ['code' => $r->code, 'role' => $r->roleLabel(), 'at' => $r->checked_in_at?->format('H:i')]),
            // The queue's pace (DECISIONS 109): people checked in over the last 10 minutes, per minute.
            'pace' => [
                'perMinute' => round($event->registrations()->where('status', 'checked_in')->where('checked_in_at', '>=', now()->subMinutes(10))->count() / 10, 1),
                'in' => $event->registrations()->where('status', 'checked_in')->count(),
                'expected' => $event->registrations()->whereIn('status', ['confirmed', 'checked_in'])->count(),
            ],
            'result' => session('checkin'),
            'added' => session('added'),
            'teams' => $event->teams()->withCount('teens')->orderBy('number')->get()->map(fn ($t) => ['id' => $t->id, 'label' => $t->label(), 'teens' => $t->teens_count]),
        ]);
    }

    /**
     * Students signed up with Lawyers Hub, not on this site (owner's request, 12 Dec). An organiser adds them
     * at the desk: a code and a pass each, checked in, optionally straight into a team. Consent was collected
     * by Lawyers Hub, and the organiser confirms that for every batch. First names are optional and stored
     * encrypted like every other name; screens show codes only.
     */
    public function addStudents(Request $request): RedirectResponse
    {
        $event = Event::current();
        $data = $request->validate([
            'names' => ['nullable', 'string', 'max:2000'],
            'count' => ['nullable', 'integer', 'between:1,40'],
            'age' => ['nullable', 'integer', 'between:'.implode(',', $event->childAges())],
            'team_id' => ['nullable', Rule::exists('teams', 'id')->where('event_id', $event->id)],
            // The paper-form fast path (DECISIONS 109): the signed form's number, so details can follow later.
            'form_ref' => ['nullable', 'string', 'max:40'],
            'consent' => ['accepted'],
        ], ['consent.accepted' => 'Confirm that '.$event->organisation->name.' has the parent or guardian consent for these students.']);

        $names = collect(preg_split('/\R/', (string) ($data['names'] ?? '')))->map(fn ($n) => trim(mb_substr($n, 0, 60)))->filter()->values();
        $count = $names->count() ?: (int) ($data['count'] ?? 0);
        if ($count < 1) {
            return back()->withErrors(['count' => 'Type the first names, one per line, or how many students to add.']);
        }
        abort_if($count > 40, 422, 'Add at most 40 students at a time.');

        $codes = DB::transaction(function () use ($event, $data, $names, $count) {
            $codes = [];
            for ($i = 0; $i < $count; $i++) {
                $r = new Registration([
                    'event_id' => $event->id,
                    'role' => 'teen',
                    'status' => 'checked_in',
                    'consent_basis' => ($data['form_ref'] ?? null) ? 'paper' : 'partner',
                    'consent_ref' => ($data['form_ref'] ?? null) ?: null,
                    'first_name' => $names[$i] ?? null,
                    'age' => $data['age'] ?? null,
                    'joining_mode' => 'in_person',
                    'team_id' => $data['team_id'] ?? null,
                    'checked_in_at' => now(),
                ]);
                $r->issuePass();
                $r->save();
                $codes[] = $r->code;
            }

            return $codes;
        });
        $team = isset($data['team_id']) ? Team::find($data['team_id']) : null;
        Audit::record(($data['form_ref'] ?? null) ? 'consent.paper' : 'students.added', $team ? 'team '.$team->number : null,
            array_filter(['count' => count($codes), 'form' => $data['form_ref'] ?? null]));

        return back()->with('added', ['codes' => $codes, 'team' => $team?->label()])
            ->with('success', trans_choice('{1} Added 1 student|[2,*] Added :count students', count($codes)).($team ? ' to '.$team->label() : ', ready for the team draw').'.');
    }

    /**
     * Pass cards for students added at the desk (DECISIONS 95): they have no email, so nothing else gets them
     * their pass. One card each with the code and the pass QR: scanning it opens their pass, from which they join
     * their team, vote and give feedback. Codes only, never a name. `codes` picks some; otherwise every checked-in
     * student without a parent contact on this site.
     */
    public function passCards(Request $request): \Illuminate\Http\Response
    {
        $codes = collect(explode(',', (string) $request->query('codes')))->map(fn ($c) => strtoupper(trim($c)))->filter()->unique();
        $query = Event::current()->registrations()->with('team')->where('role', 'teen')->where('status', 'checked_in')->whereNotNull('qr_token')->orderBy('code');
        $regs = $codes->isNotEmpty() ? $query->whereIn('code', $codes->all())->get() : $query->whereDoesntHave('guardian')->get();
        abort_if($regs->isEmpty(), 404, 'No students to print cards for.');

        $cards = $regs->map(fn (Registration $r) => [
            'code' => $r->code,
            'team' => $r->team?->label(),
            'qr' => 'data:image/svg+xml;base64,'.base64_encode((new Builder(
                writer: new SvgWriter, data: route('pass.show', $r->qr_token), size: 220, margin: 4,
            ))->build()->getString()),
        ])->all();
        Audit::record('students.cards', null, ['count' => count($cards)]);

        return Pdf::view('pdf.pass-cards', ['event' => Event::current()->publicFacts(), 'cards' => $cards])
            ->stream('pass-cards.pdf')->header('Cache-Control', 'private, no-store');
    }

    /** Paper backup for the welcome desk: every code with what to do. No names. */
    public function checkinSheet(): \Illuminate\Http\Response
    {
        $event = Event::current();
        $regs = $event->registrations()->with('team')->orderBy('code')->get();
        $row = function (Registration $r) {
            [$status, $class] = match ($r->status) {
                'confirmed' => [$r->isTeen() ? 'Consent given' : ($r->cleared ? 'Cleared' : 'Not cleared: no team'), ''],
                'checked_in' => ['Checked in '.$r->checked_in_at?->format('H:i'), 'done'],
                'pending_consent' => ['No consent: do not admit', 'stop'],
                default => ['Withdrawn: do not admit', 'stop'],
            };

            return [
                'code' => $r->code,
                'detail' => $r->isTeen() ? trim($r->age.' · '.$r->county, ' ·') : $r->roleLabel(),
                'team' => $r->team?->number,
                'status' => $status,
                'class' => $class,
            ];
        };

        return Pdf::view('pdf.checkin-sheet', [
            'event' => $event->publicFacts(),
            'printedAt' => now()->format('j M, H:i'),
            'groups' => [
                'Teens' => $regs->where('role', 'teen')->map($row)->values()->all(),
                'Adults' => $regs->where('role', '!=', 'teen')->map($row)->values()->all(),
            ],
        ])->download(Event::current()->fileName('check-in-sheet.pdf'));
    }

    public function checkinStore(Request $request): RedirectResponse|JsonResponse
    {
        $value = trim((string) $request->validate(['value' => ['required', 'string', 'max:500'], 'scanned_at' => ['nullable', 'date']])['value']);
        $token = null;
        if (preg_match('#/pass/([A-Za-z0-9]+)#', $value, $m)) {
            $token = $m[1];
        }
        $code = strtoupper(preg_replace('/\s+/', '', $value));
        if (preg_match('/^([TMCJ])-?(\d{1,7})$/', $code, $m)) {
            $code = sprintf('%s-%04d', $m[1], (int) $m[2]);
        }

        $r = Event::current()->registrations()
            ->when($token, fn ($q) => $q->where('qr_token', $token), fn ($q) => $q->where('code', $code))
            ->first();

        if (! $r) {
            return $this->checkinResult($request, ['ok' => false, 'message' => 'No pass found for "'.e(substr($value, 0, 40)).'".']);
        }
        if ($r->status === 'pending_consent') {
            return $this->checkinResult($request, ['ok' => false, 'code' => $r->code, 'message' => $r->code.' has no parent consent yet. Do not admit. Ask the Safeguarding Lead.']);
        }
        if ($r->status === 'withdrawn') {
            return $this->checkinResult($request, ['ok' => false, 'code' => $r->code, 'message' => $r->code.' is withdrawn. Do not admit.']);
        }
        if ($r->status === 'checked_in') {
            return $this->checkinResult($request, ['ok' => true, 'code' => $r->code, 'message' => $r->code.' was already checked in at '.$r->checked_in_at?->format('H:i').'.']);
        }

        // A scan queued while the desk had no signal keeps the time it was made (within the last 12 hours).
        $at = $request->date('scanned_at');
        $at = $at && $at->isPast() && $at->gt(now()->subHours(12)) ? $at : now();
        $r->update(['status' => 'checked_in', 'checked_in_at' => $at]);
        $extra = '';
        if (! $r->isTeen() && ! $r->cleared && $r->role !== 'judge') {
            $extra = ' Not cleared yet: send to the Safeguarding Lead before joining a team.';
        }
        if ($r->isTeen() && $r->noPhotos()) {
            $extra .= ' No-Photo wristband.';
        }

        return $this->checkinResult($request, ['ok' => true, 'code' => $r->code, 'message' => $r->code.' ('.$r->roleLabel().') checked in.'.$extra]);
    }

    /** A check-in result: a flash for the page, or JSON for scans that were queued offline and sync later. */
    private function checkinResult(Request $request, array $result): RedirectResponse|JsonResponse
    {
        return $request->expectsJson() ? response()->json($result) : back()->with('checkin', $result);
    }

    public function teams(): Response
    {
        $event = Event::current();
        $teams = $event->teams()->with(['members' => fn ($q) => $q->orderBy('code')])->orderBy('number')->get();
        $regs = $event->registrations()->get();
        // Where each person came from (ROADMAP-V5 A5): the family form's F- code or the school consent's S- code.
        $groups = self::groupLabels($event);
        $group = fn (Registration $r) => ($k = $r->groupKey()) ? ['key' => $k, 'label' => $groups[$k] ?? $k] : null;
        $mentors = User::query()->withRole('mentor')->orderBy('name')->get(['id', 'name', 'team_id', 'disabled_at']);
        $names = DeckAnswer::query()->whereIn('team_id', $teams->pluck('id'))->where('step', 'team')->where('field', 'name')->pluck('value', 'team_id');

        return Inertia::render('Admin/Teams', [
            'teams' => $teams->map(fn (Team $t) => [
                'id' => $t->id,
                'number' => $t->number,
                'stream' => $t->stream,
                'label' => $t->label(),
                'locked' => (bool) $t->locked,
                'teens' => $t->members->where('role', 'teen')->map(fn ($r) => ['id' => $r->id, 'code' => $r->code, 'group' => $group($r)])->values(),
                'adults' => $t->members->where('role', '!=', 'teen')->map(fn ($a) => ['id' => $a->id, 'code' => $a->code, 'role' => $a->roleLabel()])->values(),
                // The name the team chose (DECISIONS 107), so organisers can see a made-up one.
                'name' => $names[$t->id] ?? null,
                'joinCode' => $t->joinCode(),
                'progress' => TeamWorkspace::state($t, TeamWorkspace::VIEW_ORGANISER)['progress'],
                // Staff logins who lead this group (DECISIONS 99). Staff page only: names never reach team screens.
                'mentors' => $mentors->where('team_id', $t->id)->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'off' => $u->isDisabled()])->values(),
            ]),
            // Who can still be put on a team by hand (DECISIONS 107): codes only.
            'unplaced' => [
                'teens' => $regs->where('role', 'teen')->whereNull('team_id')->whereIn('status', ['confirmed', 'checked_in'])
                    ->filter(fn ($r) => $r->inHackathon())->sortBy('code')
                    ->map(fn ($r) => ['id' => $r->id, 'code' => $r->code, 'here' => $r->status === 'checked_in', 'group' => $group($r)])->values(),
                'adults' => $regs->whereIn('role', Registration::TEAM_ADULT_ROLES)->whereNull('team_id')->where('cleared', true)
                    ->whereIn('status', ['confirmed', 'checked_in'])->sortBy('code')
                    ->map(fn ($r) => ['id' => $r->id, 'code' => $r->code, 'role' => $r->roleLabel()])->values(),
            ],
            'unplacedMentors' => $mentors->whereNull('disabled_at')->filter(fn (User $u) => ! $teams->contains('id', $u->team_id))
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'pool' => [
                'checkedIn' => $regs->where('role', 'teen')->where('status', 'checked_in')->count(),
                'confirmed' => $regs->where('role', 'teen')->where('status', 'confirmed')->count(),
                'adultsCleared' => $regs->whereIn('role', Registration::TEAM_ADULT_ROLES)->where('cleared', true)->whereIn('status', ['confirmed', 'checked_in'])->count(),
            ],
            'teamSize' => $event->setting('team_size'),
            'groupCount' => $regs->where('role', 'teen')->whereIn('status', ['confirmed', 'checked_in'])->filter(fn ($r) => $r->inHackathon())
                ->map(fn ($r) => $r->groupKey())->filter()->unique()->count(),
            'adultsPerTeam' => $event->setting('adults_per_team'),
            // How Make teams starts, as set on Judging and teams (DECISIONS 129).
            'drawDefaults' => ['way' => $event->setting('team_way', 'random'), 'mix' => $event->setting('team_mix', 'mix')],
        ]);
    }

    // The teams page's own actions return to it by name, not back(): one organiser on two screens shares a session,
    // and "back" is whichever page they opened last (DECISIONS 113).
    public function draw(Request $request, TeamDraw $draw): RedirectResponse
    {
        $data = $request->validate([
            'max' => ['nullable', 'integer', 'min:1', 'max:20'],
            'mode' => ['nullable', Rule::in(TeamDraw::MODES)],
        ]);
        $options = ['mode' => $data['mode'] ?? 'random', 'keep_groups' => $request->boolean('keep_groups'), 'spread_schools' => $request->boolean('spread_schools')];
        $result = $draw->run(Event::current(), $request->boolean('include_confirmed'), null, $data['max'] ?? null, $options);
        Audit::record('team.draw', null, ['teams' => $result['teams'], 'teens' => $result['teens'], 'mentors' => $result['mentors'], 'locked' => $result['locked'], ...$options]);
        if ($result['teams'] === 0) {
            return to_route('admin.teams')->with('error', $result['locked']
                ? 'No teens left to draw: everyone is on a locked team, or not checked in yet.'
                : 'No teens to draw yet. Check teens in first (or include confirmed teens).');
        }
        $msg = ($options['mode'] === 'groups' ? 'Made ' : 'Drew ').trans_choice('{1} 1 team|[2,*] :count teams', $result['teams']).' from '.trans_choice('{1} 1 teen|[2,*] :count teens', $result['teens'])
            .', with '.trans_choice('{0} no adults|{1} 1 adult|[2,*] :count adults', $result['adults'])
            .' and '.trans_choice('{0} no mentor logins|{1} 1 mentor login|[2,*] :count mentor logins', $result['mentors']).'.';
        if ($result['short_adults'] > 0) {
            $msg .= " Short of {$result['short_adults']} cleared adults.";
        }
        if ($result['locked'] > 0) {
            $msg .= ' '.trans_choice('{1} The locked team stayed as it was.|[2,*] The :count locked teams stayed as they were.', $result['locked']);
        }

        return to_route('admin.teams')->with('success', $msg);
    }

    /** Adds an empty team after the last one, for organisers who make the teams by hand (DECISIONS 107). Audited. */
    public function createTeam(Request $request): RedirectResponse
    {
        $event = Event::current();
        // Several at once, for organisers who make every team by hand (ROADMAP-V5 A5).
        $count = (int) ($request->validate(['count' => ['nullable', 'integer', 'min:1', 'max:50']])['count'] ?? 1) ?: 1;
        // Two organisers adding teams at once can pick the same next number; SQLite ignores the row lock, so the
        // unique number refuses the second, and it tries again with fresh numbers (found by the browser tests in CI).
        for ($attempt = 1; ; $attempt++) {
            try {
                $made = DB::transaction(function () use ($event, $count) {
                    $next = (int) $event->teams()->lockForUpdate()->max('number');

                    return collect(range(1, $count))->map(fn ($i) => Team::create([
                        'event_id' => $event->id,
                        'number' => $next + $i,
                        'stream' => $event->trackFor($next + $i),
                    ]));
                });
                break;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 5) {
                    throw $e;
                }
                usleep(random_int(20_000, 120_000));
            }
        }
        foreach ($made as $team) {
            $team->joinCode();
            Audit::record('team.created', 'team '.$team->id, ['team' => $team->number]);
        }

        return to_route('admin.teams')->with('success', $count === 1
            ? "Added Team {$made[0]->number}. Move teens into it from their team or the Not on a team list."
            : "Added Teams {$made->first()->number} to {$made->last()->number}. Move teens or whole groups into them.");
    }

    /** Locks a team so a new draw leaves it, and the people and mentors on it, as they are (ROADMAP-V5 A5). Audited. */
    public function lockTeam(Request $request, Team $team): RedirectResponse
    {
        abort_unless($team->event_id === Event::current()->id, 404);
        $locked = $request->validate(['locked' => ['required', 'boolean']])['locked'];
        $team->forceFill(['locked' => (bool) $locked])->save();
        Audit::record('team.locked', 'team '.$team->id, ['team' => $team->number, 'locked' => (bool) $locked]);

        return to_route('admin.teams')->with('success', $locked ? "Team {$team->number} is locked: a new draw leaves it as it is." : "Team {$team->number} is unlocked.");
    }

    /**
     * Moves everyone in a group (a family form or a school's consent) who can be on a hackathon team to one team,
     * or off the teams (ROADMAP-V5 A5). Codes only on screen. Audited.
     */
    public function moveGroup(Request $request): RedirectResponse
    {
        $event = Event::current();
        $data = $request->validate([
            'group' => ['required', 'string', 'regex:/^[HS]\d+$/'],
            'team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')->where('event_id', $event->id)],
        ]);
        $column = $data['group'][0] === 'H' ? 'household_id' : 'consent_grant_id';
        $people = $event->registrations()->where('role', 'teen')->where($column, (int) substr($data['group'], 1))
            ->whereIn('status', ['confirmed', 'checked_in'])->get()->filter(fn (Registration $r) => $r->inHackathon());
        if ($people->isEmpty()) {
            return to_route('admin.teams')->with('error', 'Nobody in that group can join a hackathon team.');
        }
        $team = isset($data['team_id']) ? Team::find($data['team_id']) : null;
        DB::transaction(function () use ($people, $team) {
            foreach ($people as $r) {
                $from = $r->team_id;
                $r->forceFill(['team_id' => $team?->id])->save();
                if ($from && $from !== $team?->id) {
                    TeamDevice::query()->where('team_id', $from)->where('registration_id', $r->id)->delete();
                    Team::query()->whereKey($from)->where('rep_registration_id', $r->id)->update(['rep_registration_id' => null]);
                }
            }
        });
        $label = self::groupLabels($event)[$data['group']] ?? 'The group';
        Audit::record('team.group', $data['group'], ['team' => $team?->number, 'people' => $people->count()]);

        return to_route('admin.teams')->with('success', $team ? "{$label} ({$people->count()}) is now in Team {$team->number}." : "{$label} ({$people->count()}) is not on a team now.");
    }

    /** "Family F-0003" or "School S-0002" for each group key. Codes only, never a name. */
    private static function groupLabels(Event $event): array
    {
        $out = [];
        foreach (Household::query()->where('event_id', $event->id)->pluck('code', 'id') as $id => $code) {
            $out['H'.$id] = "Family {$code}";
        }
        foreach (ConsentGrant::query()->where('event_id', $event->id)->pluck('code', 'id') as $id => $code) {
            $out['S'.$id] = "School {$code}";
        }

        return $out;
    }

    /** Takes away a team with nobody in it (DECISIONS 107). Its mentors go back to Not on a team. Audited. */
    public function deleteTeam(Team $team): RedirectResponse
    {
        abort_unless($team->event_id === Event::current()->id, 404);
        if ($team->members()->exists()) {
            return to_route('admin.teams')->with('error', "Team {$team->number} still has people in it. Move them out first.");
        }
        DB::transaction(function () use ($team) {
            User::query()->where('team_id', $team->id)->update(['team_id' => null]);
            $team->delete();
        });
        Audit::record('team.removed', 'team '.$team->id, ['team' => $team->number]);

        return to_route('admin.teams')->with('success', "Took away Team {$team->number}.");
    }

    /**
     * Moves a teen or a cleared adult to another team, or off the teams (DECISIONS 107). Codes only on screen.
     * Teens in the 13-17 track (or with no track) and adult participants (DECISIONS 109) who are confirmed or checked in; adults only once cleared.
     */
    public function moveMember(Request $request, Registration $registration): RedirectResponse
    {
        $event = Event::current();
        abort_unless($registration->event_id === $event->id, 404);
        $isTeen = $registration->isTeen();
        $allowed = $isTeen
            ? in_array($registration->status, ['confirmed', 'checked_in'], true) && $registration->inHackathon()
            : in_array($registration->role, Registration::TEAM_ADULT_ROLES, true) && $registration->cleared && in_array($registration->status, ['confirmed', 'checked_in'], true);
        if (! $allowed) {
            return to_route('admin.teams')->with('error', $isTeen ? "{$registration->code} cannot join a hackathon team: only confirmed participants aged {$event->ages()[0]} or over." : "{$registration->code} cannot join a team until they are cleared.");
        }
        $data = $request->validate(['team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')->where('event_id', $event->id)]]);
        $team = isset($data['team_id']) ? Team::find($data['team_id']) : null;
        $from = $registration->team_id;

        DB::transaction(function () use ($registration, $team, $from) {
            $registration->forceFill(['team_id' => $team?->id])->save();
            if ($from && $from !== $team?->id) {
                // Their phone signed in to the old team stops there; they join the new team with their pass.
                TeamDevice::query()->where('team_id', $from)->where('registration_id', $registration->id)->delete();
                Team::query()->whereKey($from)->where('rep_registration_id', $registration->id)->update(['rep_registration_id' => null]);
            }
        });
        Audit::record('team.member', 'registration '.$registration->id, ['team' => $team?->number]);

        return to_route('admin.teams')->with('success', $team ? "{$registration->code} is now in Team {$team->number}." : "{$registration->code} is not on a team now.");
    }

    /** Moves a mentor login to another team, or takes them off teams (DECISIONS 99). Audited. */
    public function moveMentor(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'mentor', 404);
        $event = Event::current();
        $data = $request->validate(['team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')->where('event_id', $event->id)]]);
        $team = isset($data['team_id']) ? Team::find($data['team_id']) : null;
        $user->forceFill(['team_id' => $team?->id])->save();
        // A screen they opened for their old team stops there; they open their new team's from /mentor.
        TeamDevice::query()->where('user_id', $user->id)->when($team, fn ($q) => $q->where('team_id', '!=', $team->id))->delete();
        Audit::record('team.mentor', 'user '.$user->id, ['team' => $team?->number]);

        return to_route('admin.teams')->with('success', $team ? "{$user->name} now mentors Team {$team->number}." : "{$user->name} is not on a team now.");
    }

    public function results(): Response
    {
        $event = Event::current();
        $criteria = $event->setting('criteria');
        $pitchCriteria = $event->setting('pitch_criteria', []);
        $standings = Judging::standings($event);

        $rows = $standings->map(function (array $r) use ($criteria, $pitchCriteria) {
            $t = $r['team'];
            $deck = $t->scores->where('round', 'deck');
            $pitch = $t->scores->where('round', 'pitch');
            $avg = [];
            foreach (array_keys($criteria) as $k) {
                $given = $deck->filter(fn ($s) => isset($s->criteria[$k]));
                $avg[$k] = $given->count() ? round($given->avg(fn ($s) => $s->criteria[$k]), 1) : null;
            }
            foreach (array_keys($pitchCriteria) as $k) {
                $avg['pitch_'.$k] = $pitch->count() ? round($pitch->avg(fn ($s) => $s->criteria[$k] ?? 0), 1) : null;
            }

            return [
                'id' => $t->id,
                'label' => $t->label(),
                'judges' => $r['deckJudges'],
                'average' => $r['deck'],
                'pitch' => $r['pitch'],
                'pitchJudges' => $r['pitchJudges'],
                'final' => $r['final'],
                'shortlisted' => $r['shortlisted'],
                'criteria' => $avg,
                'comments' => $t->scores->pluck('comment')->filter()->values(),
                'alerts' => [...Judging::alerts($deck->pluck('criteria'), $criteria), ...Judging::alerts($pitch->pluck('criteria'), $pitchCriteria)],
            ];
        })->values();

        $certificates = app(CertificateService::class);

        return Inertia::render('Admin/Results', [
            'rows' => $rows,
            'calibration' => [
                'judges' => Judging::calibrationScores($event)->map(fn ($c) => ['name' => $c->judge?->name, 'criteria' => $c->criteria, 'total' => $c->total])->values(),
                'alerts' => Judging::alerts(Judging::calibrationScores($event)->pluck('criteria'), $criteria),
            ],
            'spreadAlert' => (int) $event->setting('spread_alert', 2),
            'feedback' => Feedback::summary($event) + [
                'pending' => Feedback::comments($event, 'pending'),
                'approved' => Feedback::comments($event, 'approved'),
                'hidden' => Feedback::comments($event, 'hidden'),
                'scale' => config('workspace.feedback.scale'),
                'flagLabels' => WordFilter::LABELS,
            ],
            'certificates' => ['pending' => $certificates->pending()->count(), 'sent' => $certificates->sentCount()],
            'criteria' => collect($criteria)->map(fn ($c, $k) => ['key' => $k, 'label' => $c['label'], 'weight' => $c['weight'], 'lens' => $c['lens'] ?? 'all'])->values(),
            'pitchCriteria' => collect($pitchCriteria)->map(fn ($c, $k) => ['key' => 'pitch_'.$k, 'label' => $c['label'], 'weight' => $c['weight']])->values(),
            'shortlist' => [
                'size' => (int) $event->setting('shortlist', 5),
                'suggested' => Judging::suggestedShortlist($event)->pluck('id')->values(),
                'pitchShare' => (float) $event->setting('pitch_share', 0.5),
            ],
        ]);
    }

    /**
     * Saves the shortlist (owner's request, 12 Dec): the teams that pitch live. The organiser starts from the
     * top deck scores and can swap teams before announcing. An empty list clears it.
     */
    public function shortlist(Request $request): RedirectResponse
    {
        $event = Event::current();
        $size = (int) $event->setting('shortlist', 5);
        $data = $request->validate([
            'teams' => ['present', 'array', 'max:'.$size],
            'teams.*' => ['integer', Rule::exists('teams', 'id')->where('event_id', $event->id)],
        ], ['teams.max' => "Pick at most {$size} teams."]);
        $ids = array_map('intval', $data['teams']);

        DB::transaction(function () use ($event, $ids) {
            $event->teams()->whereNotIn('id', $ids)->update(['shortlisted_at' => null]);
            $event->teams()->whereIn('id', $ids)->whereNull('shortlisted_at')->update(['shortlisted_at' => now()]);
        });
        $numbers = $event->teams()->whereIn('id', $ids)->orderBy('number')->pluck('number')->all();
        Audit::record('judging.shortlist', null, ['teams' => $numbers]);

        return back()->with('success', $numbers
            ? 'Shortlist saved: Team '.implode(', Team ', $numbers).'. Judges now see their pitches.'
            : 'Shortlist cleared.');
    }

    public function wall(): Response
    {
        $event = Event::current();
        $lines = DeclarationLine::query()->with('team')->latest()->get();

        return Inertia::render('Admin/Wall', [
            'wallUrl' => $event->wallUrl(),
            'lines' => $lines->map(fn ($l) => [
                'id' => $l->id, 'text' => $l->text, 'team' => $l->team?->label(), 'approved' => $l->approved, 'source' => $l->source,
            ]),
            'ratings' => WallData::clauses($event),
        ]);
    }

    /** A new wall link, when the old one has got out: screens on the old one stop (DECISIONS 134). */
    public function renewWallLink(): RedirectResponse
    {
        Event::current()->renewWallLink();
        Audit::record('wall.link');

        return back()->with('success', 'New wall link made. The old one has stopped: open the wall again on the hall screen.');
    }

    public function approveLine(DeclarationLine $line): RedirectResponse
    {
        $line->update(['approved' => ! $line->approved, 'approved_at' => $line->approved ? null : now()]);
        Audit::record('moderation.line', 'line '.$line->id, ['result' => $line->approved ? 'approved' : 'hidden']);

        return back()->with('success', $line->approved ? 'Line approved for the wall.' : 'Line hidden from the wall.');
    }

    public function deleteLine(DeclarationLine $line): RedirectResponse
    {
        Audit::record('moderation.line', 'line '.$line->id, ['result' => 'removed']);
        $line->delete();

        return back()->with('success', 'Line removed.');
    }

    public function handover(): \Illuminate\Http\Response
    {
        Audit::record('export.handover', 'hand-over CSV');

        return response((new HandoverReport)->csv(), 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.Event::current()->fileName('handover-report.csv').'"',
        ]);
    }

    public function handoverPdf(): \Illuminate\Http\Response
    {
        Audit::record('export.handover', 'hand-over PDF');

        return (new HandoverReport)->pdf()->download(Event::current()->fileName('handover-report.pdf'));
    }

    /** Everything Lawyers Hub needs after the day, in one zip, with no names or contacts. */
    public function lawyersHubExport(): BinaryFileResponse
    {
        Audit::record('export.lawyers_hub', 'export zip');

        return response()->download((new HandoverReport)->zip(), Event::current()->fileName('export-'.now()->format('Y-m-d').'.zip'), [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend();
    }

    public function sendCertificates(CertificateService $certificates): RedirectResponse
    {
        $n = $certificates->sendAll();
        Audit::record('certificates.send', null, ['sent' => $n]);

        return back()->with('success', $n ? "Certificate links are on their way to {$n} ".($n === 1 ? 'guardian' : 'guardians').'. Messages shows how many are still to go.' : 'No certificates waiting to be sent.');
    }

    /** Names and guardian details: Safeguarding Lead only (enforced by the `see-names` gate on the route). */
    public function safeguarding(): Response
    {
        $teens = Event::current()->registrations()->with(['guardian', 'consentGrant'])->where('role', 'teen')->orderBy('code')->get();
        Audit::record('safeguarding.view', null, ['teens' => $teens->count()]);

        return Inertia::render('Admin/Safeguarding', [
            'erasable' => PersonErasure::identifiable()->pluck('id'),
            'rows' => $teens->map(fn (Registration $r) => [
                'id' => $r->id,
                'code' => $r->code,
                'firstName' => $r->first_name,
                'age' => $r->age,
                'county' => $r->county,
                'accessNeeds' => $r->access_needs,
                'status' => $r->status,
                'guardianName' => $r->guardian?->name,
                'guardianPhone' => $r->guardian?->phone,
                'guardianEmail' => $r->guardian?->email,
                'consent' => $r->consentStatus(),
                'consentAt' => $r->guardian?->consent_at?->format('j M H:i') ?? $r->consentGrant?->code ?? $r->consent_ref,
                'photo' => $r->guardian?->photo_preference ?? ($r->no_photos ? 'no_photos' : null),
                'day0' => (bool) $r->guardian?->day0_booked,
            ]),
        ]);
    }

    /** Who did what on the staff side (roadmap v3, J1). Safeguarding Lead only, like the names. */
    public function audit(): Response
    {
        $rows = AuditLog::query()->ofOrganisation(Event::current()->organisation_id)->with('user:id,name')->latest('id')->limit(300)->get();

        return Inertia::render('Admin/Audit', [
            'total' => AuditLog::query()->ofOrganisation(Event::current()->organisation_id)->count(),
            'rows' => $rows->map(fn (AuditLog $a) => [
                'id' => $a->id,
                'when' => $a->created_at?->format('j M H:i'),
                'who' => $a->user?->name ?? ($a->user_id ? 'Removed login' : 'Server console'),
                'action' => AuditLog::LABELS[$a->action] ?? $a->action,
                'subject' => $a->subject,
                'details' => collect($a->meta ?? [])->map(fn ($v, $k) => str_replace('_', ' ', $k).': '.(is_array($v) ? implode(', ', $v) : (is_bool($v) ? ($v ? 'yes' : 'no') : $v)))->implode(' · ') ?: null,
            ]),
        ]);
    }

    private function teenRows($regs): array
    {
        $canSee = Gate::allows('see-names');

        return collect($regs)->map(fn (Registration $r) => array_filter([
            'id' => $r->id,
            'code' => $r->code,
            'name' => $canSee ? $r->first_name : null,
            'age' => $r->age,
            'county' => $r->county,
            'joining' => $r->joiningLabel(),
            'status' => $r->status,
            'consent' => $r->consentStatus(),
            'day0' => $r->guardian?->day0_booked ? 'Booked' : 'Not yet',
            'team' => $r->team?->number,
        ], fn ($v) => $v !== null))->values()->all();
    }

    private function adultRows($regs): array
    {
        return collect($regs)->map(fn (Registration $r) => [
            'id' => $r->id,
            'code' => $r->code,
            'name' => $r->full_name,
            'organisation' => $r->organisation,
            'role' => $r->roleLabel(),
            'status' => $r->status,
            'cleared' => $r->cleared,
            'team' => $r->team?->number,
        ])->values()->all();
    }

    private function seats(Event $event, $regs): array
    {
        $cap = $event->setting('capacity');
        $live = $regs->where('status', '!=', 'withdrawn');

        return [
            ['label' => 'Teens', 'have' => $live->where('role', 'teen')->count(), 'need' => $cap['teens']],
            ['label' => 'Mentors and technologists', 'have' => $live->where('role', 'mentor')->where('cleared', true)->count(), 'need' => $cap['mentor']],
            ['label' => 'Children officers and lawyers', 'have' => $live->where('role', 'child_officer_lawyer')->where('cleared', true)->count(), 'need' => $cap['child_officer_lawyer']],
            ['label' => 'Judges', 'have' => $live->where('role', 'judge')->count(), 'need' => $cap['judge']],
        ];
    }
}
