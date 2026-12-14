<?php

namespace App\Messaging;

use App\Models\OutboundMessage;
use App\Sms\SmsSender;
use App\Support\OrgProfile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Sends one message to a parent or an adult by the event's channel: email (the default) or SMS.
 * Falls back to the other channel when the person has no address for the main one.
 * With the SMS backup on, chosen messages (the consent link) also go by SMS beside the email.
 * Every message is stored in outbound_messages (encrypted), so the Messages log shows it.
 */
class Messenger
{
    /** Domains that never get real mail: sample data and tests. The message is logged instead. */
    private const RESERVED = ['/@example\.(com|org|net)$/i', '/\.(invalid|test|example|localhost)$/i'];

    public function __construct(private SmsSender $sms) {}

    public static function channel(): string
    {
        return config('services.messages.channel') === 'sms' ? 'sms' : 'email';
    }

    /** Whether this kind of message also goes by SMS when it went by email (MESSAGE_SMS_BACKUP). */
    public static function smsBackup(?string $purpose = 'consent_link'): bool
    {
        return self::channel() === 'email' && config('services.messages.sms_backup')
            && in_array($purpose, (array) config('services.messages.sms_backup_for'), true);
    }

    /**
     * `$logBody` is what the Messages log keeps when it must differ from what is sent: a staff
     * set-password link is never stored, so nobody who reads the log can use it (DECISIONS 89).
     */
    public function send(?string $email, ?string $phone, string $subject, string $body, ?string $purpose = null, ?int $registrationId = null, ?string $logBody = null): ?OutboundMessage
    {
        $email = $email ? trim($email) : null;
        $useEmail = $email && (self::channel() === 'email' || ! $phone);

        if ($useEmail) {
            $message = $this->email($email, $subject, $body, $purpose, $registrationId, $logBody);
            if ($phone && self::smsBackup($purpose)) {
                // The backup never stops the email: a failed SMS is logged and alerted like any other.
                try {
                    $this->sms->send($phone, $body, $purpose, $registrationId);
                } catch (\Throwable $e) {
                    Log::warning('Backup SMS did not send', ['purpose' => $purpose, 'registration_id' => $registrationId, 'error' => class_basename($e)]);
                }
            }

            return $message;
        }
        if ($phone) {
            return $this->sms->send($phone, $body, $purpose, $registrationId);
        }

        return null;
    }

    private function email(string $to, string $subject, string $body, ?string $purpose, ?int $registrationId, ?string $logBody = null): OutboundMessage
    {
        $mailer = (string) config('mail.default');
        $reserved = collect(self::RESERVED)->contains(fn ($re) => preg_match($re, $to));
        $message = OutboundMessage::create([
            'driver' => 'email', 'to' => $to, 'body' => $logBody ?? $body,
            'status' => 'queued', 'purpose' => $purpose, 'registration_id' => $registrationId,
        ]);

        if ($reserved) {
            $message->update(['status' => 'logged']);

            return $message;
        }

        try {
            // Replies go to a real, read inbox (the organisers' contact), which also helps the mail land in the inbox.
            // The organisation's own sender name and reply-to (DECISIONS 122); the address stays the install's, so
            // the mail still passes the sending domain's checks.
            $replyTo = OrgProfile::replyTo();
            $from = OrgProfile::mailName();
            Mail::raw($body, function ($m) use ($to, $replyTo, $subject, $from) {
                $m->from((string) config('mail.from.address'), $from)->to($to)->subject($subject);
                if ($replyTo) {
                    $m->replyTo($replyTo);
                }
            });
            // The log and array mailers deliver nothing: say so in the Messages log.
            $message->update(['status' => in_array($mailer, ['log', 'array'], true) ? 'logged' : 'sent']);
        } catch (\Throwable $e) {
            Log::warning('Email did not send', ['purpose' => $purpose, 'registration_id' => $registrationId, 'error' => class_basename($e)]);
            $message->update(['status' => 'failed', 'provider_response' => mb_substr($e->getMessage(), 0, 500)]);
        }

        return $message;
    }

    /** Masks an email for screens: j•••@gmail.com. */
    public static function maskEmail(?string $email): ?string
    {
        if (! $email || ! str_contains($email, '@')) {
            return null;
        }
        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 1).'•••@'.$domain;
    }
}
