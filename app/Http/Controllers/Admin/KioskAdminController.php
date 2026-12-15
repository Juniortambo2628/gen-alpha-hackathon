<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Kiosk;
use App\Services\Plans;
use App\Support\Audit;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Organisers start and stop the walk-in kiosks (ROADMAP-V5 A2, DECISIONS 116). A start link is shown once, as a
 * link and a QR code, and works once within 15 minutes.
 */
class KioskAdminController extends Controller
{
    public function index(): Response
    {
        $event = Event::current();

        return Inertia::render('Admin/Kiosks', [
            'kiosks' => Kiosk::query()->where('event_id', $event->id)->orderBy('name')->get()->map(fn (Kiosk $k) => [
                'id' => $k->id,
                'name' => $k->name,
                'status' => $k->status(),
                'people' => $k->people,
                'lastSeen' => $k->last_seen_at?->toIso8601String(),
                'startedAt' => $k->started_at?->toIso8601String(),
            ]),
            'start' => session('kiosk_start'),
            'minutes' => Kiosk::START_MINUTES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $event = Event::current();
        if ($no = Plans::refusal($event->organisation, 'kiosks')) {
            return back()->with('error', $no); // DECISIONS 131
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('kiosks', 'name')->where('event_id', $event->id)],
        ], ['name.unique' => 'There is a kiosk with this name already. Give it a new start link instead.']);
        [$kiosk, $start] = Kiosk::make($event, trim($data['name']), $request->user()->id);
        Audit::record('kiosk.made', $kiosk->name);

        return $this->withStart($kiosk, $start);
    }

    public function link(Kiosk $kiosk): RedirectResponse
    {
        abort_unless($kiosk->event_id === Event::current()->id, 404);
        $start = $kiosk->newStart();
        Audit::record('kiosk.link', $kiosk->name);

        return $this->withStart($kiosk, $start);
    }

    public function stop(Kiosk $kiosk): RedirectResponse
    {
        abort_unless($kiosk->event_id === Event::current()->id, 404);
        $kiosk->update(['stopped_at' => now(), 'token_hash' => null, 'start_hash' => null, 'start_expires_at' => null]);
        Audit::record('kiosk.stopped', $kiosk->name, ['people' => $kiosk->people]);

        return to_route('admin.kiosks')->with('success', "{$kiosk->name} is stopped. The tablet now asks for an organiser.");
    }

    private function withStart(Kiosk $kiosk, string $start): RedirectResponse
    {
        $url = route('kiosk.start', $start);
        $qr = (new Builder(writer: new SvgWriter, data: $url, size: 260, margin: 8))->build();

        return to_route('admin.kiosks')->with('kiosk_start', [
            'id' => $kiosk->id,
            'name' => $kiosk->name,
            'url' => $url,
            'qr' => $qr->getDataUri(),
        ]);
    }
}
