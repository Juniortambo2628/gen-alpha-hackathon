<?php

namespace Tests\Unit;

use App\Sms\AfricasTalkingSmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AfricasTalkingSmsSenderTest extends TestCase
{
    use RefreshDatabase;

    private function sender(): AfricasTalkingSmsSender
    {
        return new AfricasTalkingSmsSender([
            'username' => 'sandbox', 'api_key' => 'test-key', 'from' => null,
            'endpoint' => 'https://api.sandbox.africastalking.com/version1/messaging',
        ]);
    }

    public function test_sends_the_documented_request_and_records_success(): void
    {
        Http::fake(['*' => Http::response(['SMSMessageData' => ['Message' => 'Sent to 1/1', 'Recipients' => [['status' => 'Success', 'statusCode' => 101, 'number' => '+254712345678']]]], 201)]);

        $m = $this->sender()->send('+254712345678', 'Hello', 'consent_link');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.sandbox.africastalking.com/version1/messaging'
            && $r->hasHeader('apiKey', 'test-key')
            && $r->hasHeader('Accept', 'application/json')
            && $r['username'] === 'sandbox' && $r['to'] === '+254712345678' && $r['message'] === 'Hello'
            && ! isset($r['from']));
        $this->assertSame('sent', $m->fresh()->status);
    }

    public function test_a_rejected_recipient_counts_as_failed(): void
    {
        Http::fake(['*' => Http::response(['SMSMessageData' => ['Message' => 'Sent to 0/1', 'Recipients' => [['status' => 'InvalidPhoneNumber', 'statusCode' => 403, 'number' => '+254700000000']]]], 201)]);
        $this->assertSame('failed', $this->sender()->send('+254700000000', 'Hello')->fresh()->status);
    }

    public function test_http_errors_and_timeouts_are_recorded_not_thrown(): void
    {
        Http::fake(['*' => Http::response('The supplied authentication is invalid', 401)]);
        $this->assertSame('failed', $this->sender()->send('+254712345678', 'Hello')->fresh()->status);

        Http::fake(fn () => throw new ConnectionException('timed out'));
        $m = $this->sender()->send('+254712345678', 'Hello');
        $this->assertSame('failed', $m->fresh()->status);
        $this->assertStringContainsString('timed out', $m->fresh()->provider_response);
    }
}
