<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\Team;
use App\Services\CertificateService;
use App\Services\ConsentService;
use App\Services\Feedback;
use App\Services\HandoverReport;
use App\Services\Judging;
use App\Services\TeamDraw;
use App\Services\TeamWorkspace;
use App\Services\WallData;
use App\Messaging\Messenger;
use App\Support\Audit;
use App\Support\Pdf;
use App\Support\WordFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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

        return back()->with('success', 'Consent link sent again to '.$pending->count().' parents.');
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

        return back()->with('success', $registration->code.' withdrawn.');
    }

    public function export(): \Illuminate\Http\Response
    {
        Audit::record('export.registrations', 'registrations CSV');

        return response(HandoverReport::registrationsCsv(), 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="genalpha-registrations-codes-only.csv"',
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
            $teens = $event->registrations()->with('guardian')->where('role', 'teen')->whereIn('status', ['confirmed', 'checked_in'])->get();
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

        return back()->with('success', $sent ? "Reminder sent to {$sent} ".($sent === 1 ? 'person' : 'people').'.' : 'Nobody to send to yet.');
    }

    public function checkin(): Response
    {
        $recent = Event::current()->registrations()->where('status', 'checked_in')->orderByDesc('checked_in_at')->limit(12)->get();

        return Inertia::render('Admin/CheckIn', [
            'recent' => $recent->map(fn ($r) => ['code' => $r->code, 'role' => $r->roleLabel(), 'at' => $r->checked_in_at?->format('H:i')]),
            'result' => session('checkin'),
        ]);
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
        ])->download('genalpha-check-in-sheet.pdf');
    }

    public function checkinStore(Request $request): RedirectResponse|JsonResponse
    {
        $value = trim((string) $request->validate(['value' => ['required', 'string', 'max:500'], 'scanned_at' => ['nullable', 'date']])['value']);
        $token = null;
        if (preg_match('#/pass/([A-Za-z0-9]+)#', $value, $m)) {
            $token = $m[1];
        }
        $code = strtoupper(preg_replace('/\s+/', '', $value));
        if (preg_match('/^([TMCJ])-?(\d{1,4})$/', $code, $m)) {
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

        return Inertia::render('Admin/Teams', [
            'teams' => $teams->map(fn (Team $t) => [
                'id' => $t->id,
                'number' => $t->number,
                'stream' => $t->stream,
                'label' => $t->label(),
                'teens' => $t->members->where('role', 'teen')->pluck('code')->values(),
                'adults' => $t->members->where('role', '!=', 'teen')->map(fn ($a) => ['code' => $a->code, 'role' => $a->roleLabel()])->values(),
                'joinCode' => $t->joinCode(),
                'progress' => TeamWorkspace::state($t, TeamWorkspace::VIEW_ORGANISER)['progress'],
            ]),
            'pool' => [
                'checkedIn' => $regs->where('role', 'teen')->where('status', 'checked_in')->count(),
                'confirmed' => $regs->where('role', 'teen')->where('status', 'confirmed')->count(),
                'adultsCleared' => $regs->whereIn('role', Registration::TEAM_ADULT_ROLES)->where('cleared', true)->whereIn('status', ['confirmed', 'checked_in'])->count(),
            ],
            'teamSize' => $event->setting('team_size'),
            'adultsPerTeam' => $event->setting('adults_per_team'),
        ]);
    }

    public function draw(Request $request, TeamDraw $draw): RedirectResponse
    {
        $result = $draw->run(Event::current(), $request->boolean('include_confirmed'));
        Audit::record('team.draw', null, ['teams' => $result['teams'], 'teens' => $result['teens']]);
        if ($result['teams'] === 0) {
            return back()->with('error', 'No teens to draw yet. Check teens in first (or include confirmed teens).');
        }
        $msg = 'Drew '.trans_choice('{1} 1 team|[2,*] :count teams', $result['teams']).' from '.trans_choice('{1} 1 teen|[2,*] :count teens', $result['teens'])
            .', with '.trans_choice('{0} no adults|{1} 1 adult|[2,*] :count adults', $result['adults']).'.';
        if ($result['short_adults'] > 0) {
            $msg .= " Short of {$result['short_adults']} cleared adults.";
        }

        return back()->with('success', $msg);
    }

    public function results(): Response
    {
        $event = Event::current();
        $criteria = $event->setting('criteria');
        $teams = $event->teams()->with(['scores.judge'])->orderBy('number')->get();

        $rows = $teams->map(function (Team $t) use ($criteria) {
            $scores = $t->scores;
            $avg = [];
            foreach (array_keys($criteria) as $k) {
                $avg[$k] = $scores->count() ? round($scores->avg(fn ($s) => $s->criteria[$k] ?? 0), 1) : null;
            }

            return [
                'label' => $t->label(),
                'judges' => $scores->count(),
                'average' => $scores->count() ? round($scores->avg('total'), 1) : null,
                'criteria' => $avg,
                'comments' => $scores->pluck('comment')->filter()->values(),
                'alerts' => Judging::alerts($scores->pluck('criteria'), $criteria),
            ];
        })->sortByDesc(fn ($r) => $r['average'] ?? -1)->values();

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
            'criteria' => collect($criteria)->map(fn ($c, $k) => ['key' => $k, 'label' => $c['label'], 'weight' => $c['weight']])->values(),
        ]);
    }

    public function wall(): Response
    {
        $event = Event::current();
        $lines = DeclarationLine::query()->with('team')->latest()->get();

        return Inertia::render('Admin/Wall', [
            'wallUrl' => config('genalpha.wall_token') ? route('wall.show', config('genalpha.wall_token')) : null,
            'lines' => $lines->map(fn ($l) => [
                'id' => $l->id, 'text' => $l->text, 'team' => $l->team?->label(), 'approved' => $l->approved, 'source' => $l->source,
            ]),
            'ratings' => WallData::clauses($event),
        ]);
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
            'Content-Disposition' => 'attachment; filename="genalpha-handover-report.csv"',
        ]);
    }

    public function handoverPdf(): \Illuminate\Http\Response
    {
        Audit::record('export.handover', 'hand-over PDF');

        return (new HandoverReport)->pdf()->download('genalpha-handover-report.pdf');
    }

    /** Everything Lawyers Hub needs after the day, in one zip, with no names or contacts. */
    public function lawyersHubExport(): BinaryFileResponse
    {
        Audit::record('export.lawyers_hub', 'export zip');

        return response()->download((new HandoverReport)->zip(), 'genalpha-export-'.now()->format('Y-m-d').'.zip', [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend();
    }

    public function sendCertificates(CertificateService $certificates): RedirectResponse
    {
        $n = $certificates->sendAll();
        Audit::record('certificates.send', null, ['sent' => $n]);

        return back()->with('success', $n ? "Certificate links sent to {$n} ".($n === 1 ? 'guardian' : 'guardians').'.' : 'No certificates waiting to be sent.');
    }

    /** Names and guardian details: Safeguarding Lead only (enforced by the `see-names` gate on the route). */
    public function safeguarding(): Response
    {
        $teens = Event::current()->registrations()->with('guardian')->where('role', 'teen')->orderBy('code')->get();
        Audit::record('safeguarding.view', null, ['teens' => $teens->count()]);

        return Inertia::render('Admin/Safeguarding', [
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
                'consent' => $r->guardian?->consent_status,
                'consentAt' => $r->guardian?->consent_at?->format('j M H:i'),
                'photo' => $r->guardian?->photo_preference,
                'day0' => (bool) $r->guardian?->day0_booked,
            ]),
        ]);
    }

    /** Who did what on the staff side (roadmap v3, J1). Safeguarding Lead only, like the names. */
    public function audit(): Response
    {
        $rows = AuditLog::query()->with('user:id,name,role')->latest('id')->limit(300)->get();

        return Inertia::render('Admin/Audit', [
            'total' => AuditLog::query()->count(),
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
            'consent' => $r->guardian?->consent_status ?? 'pending',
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
