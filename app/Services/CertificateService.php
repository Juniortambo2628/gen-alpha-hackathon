<?php

namespace App\Services;

use App\Messaging\Messenger;
use App\Models\Event;
use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\Team;
use App\Support\Pdf;
use Barryvdh\DomPDF\PDF as Document;
use Illuminate\Support\Collection;

/**
 * Certificates of participation: one PDF per teen who was checked in on the day,
 * reached through the teen's pass link and sent to the guardian by email (or SMS).
 */
class CertificateService
{
    public function __construct(private Messenger $messenger) {}

    public static function eligible(Registration $r): bool
    {
        return $r->isTeen() && $r->status === 'checked_in' && $r->qr_token !== null;
    }

    /** Teens who attended and whose guardian has not had the certificate message yet. */
    public function pending(): Collection
    {
        $sent = OutboundMessage::query()->where('purpose', 'certificate')->pluck('registration_id');

        // Students added by hand at the desk have no guardian here: their certificate is on their pass only.
        return Event::current()->registrations()->with('guardian')->whereHas('guardian')
            ->where('role', 'teen')->where('status', 'checked_in')->whereNotNull('qr_token')
            ->whereNull('household_id') // festival family forms (DECISIONS 103): nobody is messaged
            ->whereNotIn('id', $sent)->orderBy('code')->get();
    }

    public function sentCount(): int
    {
        return OutboundMessage::query()->where('purpose', 'certificate')->distinct('registration_id')->count('registration_id');
    }

    /** Sends the certificate link to each pending guardian. Returns how many were sent. */
    public function sendAll(): int
    {
        $event = Event::current();
        $n = 0;
        foreach ($this->pending() as $r) {
            if (! $r->guardian?->email && ! $r->guardian?->phone) {
                continue;
            }
            $sent = $this->messenger->send(
                $r->guardian->email,
                $r->guardian->phone,
                $event->setting('name').': certificate of participation for '.$r->code,
                self::message($event->setting('name'), $r->code, route('pass.certificate', $r->qr_token), Messenger::channel() === 'email' && $r->guardian->email),
                'certificate',
                $r->id,
            );
            $n += $sent ? 1 : 0;
        }

        return $n;
    }

    public function pdf(Registration $r): Document
    {
        $event = Event::current();

        return Pdf::view('pdf.certificate', [
            'code' => $r->code,
            'firstName' => $r->first_name ?: $r->code,
            'teamLabel' => $r->team ? sprintf('as part of Team %d in the %s stream', $r->team->number, Team::STREAMS[$r->team->stream] ?? $r->team->stream) : null,
            'badges' => $r->team ? array_map(fn ($b) => config("workspace.badges.$b.label"), Bonus::badges($r->team, $event)) : [],
            'event' => $event->publicFacts() + ['festival_long' => $event->setting('festival_long')],
            'logos' => [
                'festival' => Pdf::image('brand/altf-2026.png'),
                'lawyershub' => Pdf::image('brand/lawyershub-logo.png'),
                'state' => Pdf::image('brand/state-department-children-services.png'),
            ],
        ], 'landscape');
    }

    /**
     * The certificate message. By email it always links /ideas; by SMS only when that fits in the same number
     * of SMS parts (no extra cost).
     */
    public static function message(string $name, string $code, string $certificateUrl, bool $email = false): string
    {
        $text = sprintf('%s: thank you for letting %s take part. Their certificate of participation is here: %s', $name, $code, $certificateUrl);
        $withIdeas = $text.' What happened to the ideas: '.route('ideas');

        return $email || self::smsParts($withIdeas) === self::smsParts($text) ? $withIdeas : $text;
    }

    /** SMS parts for plain GSM text: 160 characters in one, 153 per part when split. */
    public static function smsParts(string $text): int
    {
        $n = mb_strlen($text);

        return $n <= 160 ? 1 : (int) ceil($n / 153);
    }
}
