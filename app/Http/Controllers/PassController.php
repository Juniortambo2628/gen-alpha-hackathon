<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Registration;
use App\Services\CertificateService;
use App\Services\Feedback;
use App\Services\RoomVote;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Inertia\Inertia;
use Inertia\Response;

class PassController extends Controller
{
    public function show(string $token): Response
    {
        $registration = $this->find($token);

        return Inertia::render('Public/Pass', [
            'code' => $registration->code,
            'role' => $registration->roleLabel(),
            'status' => $registration->status,
            'isTeen' => $registration->isTeen(),
            'qrUrl' => route('pass.qr', $token),
            'checkedIn' => $registration->status === 'checked_in',
            'team' => $registration->isTeen() && $registration->status === 'checked_in' && $registration->team
                ? ['label' => $registration->team->label(), 'joinUrl' => route('pass.join', $token)] : null,
            'feedbackUrl' => RoomVote::canVote($registration) && Feedback::isOpen(Event::current()) ? route('pass.feedback', $token) : null,
            'voteUrl' => RoomVote::canVote($registration) ? route('pass.vote', $token) : null,
            'voteOpen' => RoomVote::canVote($registration) && in_array('open', RoomVote::states(Event::current()), true),
            'certificateUrl' => CertificateService::eligible($registration) ? route('pass.certificate', $token) : null,
        ]);
    }

    /** Certificate of participation: teens who were checked in on the day. */
    public function certificate(string $token, CertificateService $certificates): \Illuminate\Http\Response
    {
        $registration = $this->find($token);
        abort_unless(CertificateService::eligible($registration), 404);

        return $certificates->pdf($registration)->stream('certificate-'.$registration->code.'.pdf')
            ->header('X-Robots-Tag', 'noindex')
            ->header('Cache-Control', 'private, no-store');
    }

    public function qr(string $token): \Illuminate\Http\Response
    {
        $registration = $this->find($token);
        $result = (new Builder(
            writer: new SvgWriter,
            data: route('pass.show', $registration->qr_token),
            size: 320,
            margin: 8,
        ))->build();

        return response($result->getString(), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=3600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private function find(string $token): Registration
    {
        $registration = Registration::anyEvent()->where('qr_token', $token)->first(); // a pass works in any event
        abort_unless($registration && $registration->isConfirmed(), 404);
        // A pass opens its own event in this browser (DECISIONS 118), so the workspace it leads to is that event's.
        Event::choose($registration->event);

        return $registration;
    }
}
