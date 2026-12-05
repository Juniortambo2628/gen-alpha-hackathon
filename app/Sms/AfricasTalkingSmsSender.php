<?php

namespace App\Sms;

use App\Models\OutboundMessage;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Africa's Talking bulk SMS API. Enable with SMS_DRIVER=africastalking and the AFRICASTALKING_* settings. */
class AfricasTalkingSmsSender implements SmsSender
{
    public function __construct(private array $config) {}

    public function send(string $to, string $body, ?string $purpose = null, ?int $registrationId = null): OutboundMessage
    {
        $message = OutboundMessage::create([
            'driver' => 'africastalking', 'to' => $to, 'body' => $body, 'status' => 'queued',
            'purpose' => $purpose, 'registration_id' => $registrationId,
        ]);

        try {
            $payload = array_filter([
                'username' => $this->config['username'] ?? null,
                'to' => $to,
                'message' => $body,
                'from' => $this->config['from'] ?? null,
            ]);
            $response = Http::asForm()->acceptJson()
                ->withHeaders(['apiKey' => (string) ($this->config['api_key'] ?? '')])
                ->timeout(15)
                ->post($this->config['endpoint'], $payload);

            // A 201 can still carry a rejected recipient (invalid number, no credit...): check each one.
            // Status codes 100 (processed), 101 (sent) and 102 (queued) mean it is on its way.
            $recipients = $response->json('SMSMessageData.Recipients') ?? [];
            $accepted = $response->successful() && $recipients !== []
                && collect($recipients)->every(fn ($r) => in_array((int) ($r['statusCode'] ?? 0), [100, 101, 102], true));

            $message->update([
                'status' => $accepted ? 'sent' : 'failed',
                'provider_response' => substr($response->body(), 0, 2000),
            ]);
        } catch (Throwable $e) {
            $message->update(['status' => 'failed', 'provider_response' => substr($e->getMessage(), 0, 2000)]);
        }

        return $message;
    }
}
