<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\OutboundMessage;
use App\Models\Rating;
use App\Models\Registration;
use App\Models\Score;
use App\Models\Team;
use App\Services\ConsentService;
use App\Services\TeamDraw;
use App\Services\WallData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

        return back()->with('success', 'Consent SMS sent again to '.$pending->count().' parents.');
    }

    public function clear(Registration $registration): RedirectResponse
    {
        abort_if($registration->isTeen(), 422);
        $registration->update(['cleared' => ! $registration->cleared]);

        return back()->with('success', $registration->code.($registration->cleared ? ' is cleared to work with teams.' : ' is no longer cleared.'));
    }

    public function withdraw(Registration $registration): RedirectResponse
    {
        $registration->update(['status' => 'withdrawn', 'team_id' => null, 'qr_token' => null]);

        return back()->with('success', $registration->code.' withdrawn.');
    }

    public function export(): StreamedResponse
    {
        $regs = Event::current()->registrations()->with(['guardian', 'team'])->orderBy('code')->get();

        return response()->streamDownload(function () use ($regs) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['code', 'role', 'status', 'age', 'county', 'joining', 'consent', 'day0_booked', 'photo', 'team', 'cleared', 'checked_in_at']);
            foreach ($regs as $r) {
                fputcsv($out, [
                    $r->code, $r->role, $r->status, $r->age, $r->county, $r->joining_mode,
                    $r->guardian?->consent_status, $r->guardian ? ($r->guardian->day0_booked ? 'yes' : 'no') : '',
                    $r->guardian?->photo_preference, $r->team?->number, $r->isTeen() ? '' : ($r->cleared ? 'yes' : 'no'),
                    $r->checked_in_at?->toDateTimeString(),
                ]);
            }
            fclose($out);
        }, 'genalpha-registrations-codes-only.csv', ['Content-Type' => 'text/csv']);
    }

    public function messages(): Response
    {
        $messages = OutboundMessage::query()->latest()->limit(100)->get();
        $codes = Registration::query()->whereIn('id', $messages->pluck('registration_id')->filter())->pluck('code', 'id');
        $canSee = Gate::allows('see-names');

        return Inertia::render('Admin/Messages', [
            'rows' => $messages->map(fn ($m) => [
                'id' => $m->id,
                'code' => $codes[$m->registration_id] ?? null,
                'purpose' => $m->purpose,
                'driver' => $m->driver,
                'status' => $m->status,
                'to' => $canSee ? $m->to : '•••'.substr((string) $m->to, -3),
                // Link text is safe to show organisers for testing the flow; names only for the Safeguarding Lead.
                'body' => $canSee ? $m->body : preg_replace('/^([^:]+: )[^(]+\(/', '$1[name hidden] (', (string) $m->body),
                'at' => $m->created_at->format('D j M, H:i'),
            ]),
        ]);
    }

    public function checkin(): Response
    {
        $recent = Event::current()->registrations()->where('status', 'checked_in')->orderByDesc('checked_in_at')->limit(12)->get();

        return Inertia::render('Admin/CheckIn', [
            'recent' => $recent->map(fn ($r) => ['code' => $r->code, 'role' => $r->roleLabel(), 'at' => $r->checked_in_at?->format('H:i')]),
            'result' => session('checkin'),
        ]);
    }

    public function checkinStore(Request $request): RedirectResponse
    {
        $value = trim((string) $request->validate(['value' => ['required', 'string', 'max:500']])['value']);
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
            return back()->with('checkin', ['ok' => false, 'message' => 'No pass found for "'.e(substr($value, 0, 40)).'".']);
        }
        if ($r->status === 'pending_consent') {
            return back()->with('checkin', ['ok' => false, 'code' => $r->code, 'message' => $r->code.' has no parent consent yet. Do not admit. Ask the Safeguarding Lead.']);
        }
        if ($r->status === 'withdrawn') {
            return back()->with('checkin', ['ok' => false, 'code' => $r->code, 'message' => $r->code.' is withdrawn. Do not admit.']);
        }
        if ($r->status === 'checked_in') {
            return back()->with('checkin', ['ok' => true, 'code' => $r->code, 'message' => $r->code.' was already checked in at '.$r->checked_in_at?->format('H:i').'.']);
        }

        $r->update(['status' => 'checked_in', 'checked_in_at' => now()]);
        $extra = '';
        if (! $r->isTeen() && ! $r->cleared && $r->role !== 'judge') {
            $extra = ' Not cleared yet: send to the Safeguarding Lead before joining a team.';
        }

        return back()->with('checkin', ['ok' => true, 'code' => $r->code, 'message' => $r->code.' ('.$r->roleLabel().') checked in.'.$extra]);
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
        if ($result['teams'] === 0) {
            return back()->with('error', 'No teens to draw yet. Check teens in first (or include confirmed teens).');
        }
        $msg = "Drew {$result['teams']} teams from {$result['teens']} teens, with {$result['adults']} adults.";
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
            ];
        })->sortByDesc(fn ($r) => $r['average'] ?? -1)->values();

        return Inertia::render('Admin/Results', [
            'rows' => $rows,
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
                'id' => $l->id, 'text' => $l->text, 'team' => $l->team?->label(), 'approved' => $l->approved,
            ]),
            'ratings' => WallData::clauses($event),
        ]);
    }

    public function approveLine(DeclarationLine $line): RedirectResponse
    {
        $line->update(['approved' => ! $line->approved, 'approved_at' => $line->approved ? null : now()]);

        return back()->with('success', $line->approved ? 'Line approved for the wall.' : 'Line hidden from the wall.');
    }

    public function deleteLine(DeclarationLine $line): RedirectResponse
    {
        $line->delete();

        return back()->with('success', 'Line removed.');
    }

    public function handover(): StreamedResponse
    {
        $event = Event::current();
        $teams = $event->teams()->with(['ratings', 'lines', 'scores'])->orderBy('number')->get();
        $clauses = $event->setting('clauses');

        return response()->streamDownload(function () use ($teams, $clauses) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['team', 'stream', 'type', 'item', 'value', 'detail']);
            foreach ($teams as $t) {
                foreach ($t->ratings as $r) {
                    fputcsv($out, ["Team {$t->number}", $t->stream, 'rating', $clauses[$r->clause] ?? $r->clause, $r->colour, $r->reason]);
                }
                foreach ($t->lines->where('approved', true) as $l) {
                    fputcsv($out, ["Team {$t->number}", $t->stream, 'declaration_line', '', $l->text, '']);
                }
                if ($t->scores->count()) {
                    fputcsv($out, ["Team {$t->number}", $t->stream, 'judging_average', '', round($t->scores->avg('total'), 1), $t->scores->count().' judges']);
                }
            }
            fclose($out);
        }, 'genalpha-handover-report.csv', ['Content-Type' => 'text/csv']);
    }

    /** Names and guardian details: Safeguarding Lead only (enforced by the `see-names` gate on the route). */
    public function safeguarding(): Response
    {
        $teens = Event::current()->registrations()->with('guardian')->where('role', 'teen')->orderBy('code')->get();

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
                'consent' => $r->guardian?->consent_status,
                'consentAt' => $r->guardian?->consent_at?->format('j M H:i'),
                'photo' => $r->guardian?->photo_preference,
                'day0' => (bool) $r->guardian?->day0_booked,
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
