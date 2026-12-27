<?php

namespace App\Services;

use App\Models\ConsentToken;
use App\Models\Event;
use App\Models\Guardian;
use App\Models\Registration;
use App\Messaging\Messenger;
use Illuminate\Support\Facades\DB;

class ConsentService
{
    public function __construct(private Messenger $messenger) {}

    /**
     * Issues a fresh single-use consent link for the teen's guardian, invalidates older ones,
     * and sends it to the parent by email (or SMS). Returns the link (shown on screen in the prototype).
     */
    public function sendLink(Registration $registration): string
    {
        $guardian = $registration->guardian;
        $guardian->tokens()->whereNull('used_at')->update(['expires_at' => now()]);

        $plain = ConsentToken::issueFor($guardian);
        $url = route('consent.show', $plain);
        $event = Event::current();

        $body = sprintf(
            '%s: %s (%s) asked to join the %s on %s. Please say yes or no, choose photo settings and book the parents briefing: %s',
            $event->setting('name'),
            $registration->first_name,
            $registration->code,
            $event->setting('name'),
            $event->setting('date_label'),
            $url,
        );
        $this->messenger->send($guardian->email, $guardian->phone,
            $event->setting('name').': please answer for '.$registration->code, $body, 'consent_link', $registration->id);

        return $url;
    }

    /** Records the guardian's answer, once for each link. Only this path can confirm a teen. */
    public function record(ConsentToken $token, bool $consent, ?string $photo, bool $day0): Registration
    {
        $registration = DB::transaction(function () use ($token, $consent, $photo, $day0) {
            // Two answers sent at the same moment both found the link unused: the second waits here, then stops.
            $token = ConsentToken::anyEvent()->whereKey($token->id)->lockForUpdate()->first();
            abort_unless($token && $token->used_at === null && $token->expires_at->isFuture(), 410, 'This link has been used or has expired.');

            /** @var Guardian $guardian */
            $guardian = $token->guardian()->lockForUpdate()->first();
            $registration = $guardian->registration;

            $token->update(['used_at' => now()]);
            $guardian->update([
                'consent_status' => $consent ? 'given' : 'declined',
                'consent_at' => now(),
                'photo_preference' => $consent ? $photo : null,
                'day0_booked' => $consent && $day0,
                'consent_wording' => ConsentPaths::wording('guardian', Event::find($registration->event_id)),
            ]);

            if ($consent) {
                $registration->status = 'confirmed';
                $registration->issuePass();
            } else {
                $registration->status = 'withdrawn';
                $registration->qr_token = null;
            }
            $registration->save();

            return $registration->setRelation('guardian', $guardian);
        });

        if ($consent) {
            $this->messenger->send(
                $registration->guardian->email,
                $registration->guardian->phone,
                Event::current()->setting('name').': '.$registration->code.' is confirmed',
                sprintf('%s: thank you. %s is confirmed. Show this pass at check-in: %s', Event::current()->setting('name'), $registration->code, route('pass.show', $registration->qr_token)),
                'pass',
                $registration->id,
            );
        }

        return $registration;
    }
}
