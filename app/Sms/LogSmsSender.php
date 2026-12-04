<?php

namespace App\Sms;

use App\Models\OutboundMessage;
use Illuminate\Support\Facades\Log;

/** Prototype driver: writes the SMS to the log and the outbound_messages table, sends nothing. */
class LogSmsSender implements SmsSender
{
    public function send(string $to, string $body, ?string $purpose = null, ?int $registrationId = null): OutboundMessage
    {
        Log::info('SMS (log driver)', ['to_suffix' => substr($to, -3), 'purpose' => $purpose, 'registration_id' => $registrationId]);

        return OutboundMessage::create([
            'driver' => 'log', 'to' => $to, 'body' => $body, 'status' => 'logged',
            'purpose' => $purpose, 'registration_id' => $registrationId,
        ]);
    }
}
