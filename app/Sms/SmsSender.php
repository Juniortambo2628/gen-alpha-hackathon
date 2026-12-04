<?php

namespace App\Sms;

use App\Models\OutboundMessage;

interface SmsSender
{
    /** Sends (or records) one SMS and returns the stored outbound message. */
    public function send(string $to, string $body, ?string $purpose = null, ?int $registrationId = null): OutboundMessage;
}
