<?php

namespace App\Jobs;

use App\Models\OutboundMessage;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Hands one email to the mail server, away from the page that asked for it (DECISIONS 142). It is tried three times
 * over six minutes before its row in the Messages log says failed. The text waits in the queue encrypted, because it
 * can hold a name or a link that the log does not keep. A message whose row was deleted meanwhile is not sent.
 */
class DeliverEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 45;

    /** Seconds before the second and the third try. */
    private const AGAIN = [60, 300];

    public function __construct(
        public int $messageId,
        public string $to,
        public string $subject,
        public string $body,
        public string $fromName,
        public ?string $replyTo,
    ) {}

    public function handle(): void
    {
        $message = OutboundMessage::anyEvent()->find($this->messageId);
        if ($message?->status !== 'queued') {
            return;
        }

        try {
            Mail::raw($this->body, function ($m) {
                $m->from((string) config('mail.from.address'), $this->fromName)->to($this->to)->subject($this->subject);
                if ($this->replyTo) {
                    $m->replyTo($this->replyTo);
                }
            });
            // The log and array mailers deliver nothing: say so in the Messages log.
            $message->update(['status' => in_array(config('mail.default'), ['log', 'array'], true) ? 'logged' : 'sent', 'provider_response' => null]);
        } catch (Throwable $e) {
            $reason = mb_substr($e->getMessage(), 0, 500);
            $wait = $this->job instanceof SyncJob ? null : (self::AGAIN[$this->attempts() - 1] ?? null);
            if ($wait) {
                $message->update(['provider_response' => $reason]);
                $this->release($wait);

                return;
            }
            Log::warning('Email did not send', ['purpose' => $message->purpose, 'registration_id' => $message->registration_id, 'error' => class_basename($e)]);
            $message->update(['status' => 'failed', 'provider_response' => $reason]);
        }
    }

    /** The worker itself was stopped, or ran out of time. */
    public function failed(?Throwable $e): void
    {
        OutboundMessage::anyEvent()->whereKey($this->messageId)->where('status', 'queued')
            ->update(['status' => 'failed', 'provider_response' => 'The mail server did not answer in time.']);
    }
}
