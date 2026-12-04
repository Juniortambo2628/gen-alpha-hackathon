<?php

namespace App\Http\Controllers;

use App\Models\Registration;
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
        ]);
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
        $registration = Registration::query()->where('qr_token', $token)->first();
        abort_unless($registration && $registration->isConfirmed(), 404);

        return $registration;
    }
}
