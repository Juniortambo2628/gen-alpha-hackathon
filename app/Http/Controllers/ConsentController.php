<?php

namespace App\Http\Controllers;

use App\Models\ConsentToken;
use App\Models\Event;
use App\Models\Guardian;
use App\Services\ConsentService;
use App\Services\ConsentPaths;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ConsentController extends Controller
{
    public function show(string $token): Response
    {
        $record = ConsentToken::findUsable($token);
        if (! $record) {
            return Inertia::render('Public/ConsentInvalid');
        }
        $registration = $record->guardian->registration;
        // A parent's link opens the child's event, whichever this browser had (DECISIONS 118).
        Event::choose($registration->event);

        return Inertia::render('Public/Consent', [
            'token' => $token,
            'teen' => [
                'firstName' => $registration->first_name,
                'age' => $registration->age,
                'code' => $registration->code,
                'joining' => $registration->joiningLabel(),
            ],
            'guardianName' => $record->guardian->name,
            'photoOptions' => collect(Guardian::PHOTO)->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'ownWords' => ConsentPaths::wording('guardian', $registration->event),
        ]);
    }

    public function store(Request $request, string $token, ConsentService $consent): RedirectResponse
    {
        $record = ConsentToken::findUsable($token);
        abort_unless($record, 410, 'This link has been used or has expired.');
        Event::use($record->guardian->registration->event);

        $data = $request->validate([
            'consent' => ['required', Rule::in(['yes', 'no'])],
            'photo_preference' => ['required_if:consent,yes', 'nullable', Rule::in(array_keys(Guardian::PHOTO))],
            'day0_booked' => ['boolean'],
        ], [
            'photo_preference.required_if' => 'Choose a photo setting.',
        ]);

        $registration = $consent->record($record, $data['consent'] === 'yes', $data['photo_preference'] ?? null, (bool) ($data['day0_booked'] ?? false));

        if ($registration->status === 'confirmed') {
            return redirect()->route('pass.show', $registration->qr_token)->with('success', 'Thank you. The seat is confirmed.');
        }

        return redirect()->route('consent.declined');
    }

    public function declined(): Response
    {
        return Inertia::render('Public/ConsentDeclined');
    }
}
