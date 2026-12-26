<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Paystack's API, for the plans (ROADMAP-V5 C2, DECISIONS 132). Only what Hatua uses: start a payment, check one, and
 * check that a webhook came from Paystack. Amounts are in the currency's subunit (cents for KES).
 *
 * The keys live in the environment (PAYSTACK_SECRET_KEY), never in the database or the code. A test key (sk_test_…)
 * takes test cards only.
 */
class Paystack
{
    public static function configured(): bool
    {
        return filled(config('services.paystack.secret_key'));
    }

    public static function testMode(): bool
    {
        return str_starts_with((string) config('services.paystack.secret_key'), 'sk_test_');
    }

    /** Starts a payment; gives the page on Paystack to send the payer to. */
    public function initialize(string $email, int $amount, string $reference, string $callback, array $metadata = []): string
    {
        $data = $this->call('post', '/transaction/initialize', [
            'email' => $email,
            'amount' => $amount,
            'currency' => config('services.paystack.currency'),
            'reference' => $reference,
            'callback_url' => $callback,
            'metadata' => $metadata,
        ]);

        return $data['authorization_url'] ?? throw new RuntimeException('Paystack gave no payment page.');
    }

    /** What Paystack knows of a payment: status, amount, currency, paid_at, channel. */
    public function verify(string $reference): array
    {
        return $this->call('get', '/transaction/verify/'.rawurlencode($reference));
    }

    /** Whether a webhook's body was signed with our secret key (HMAC SHA-512, in x-paystack-signature). */
    public static function signed(string $body, ?string $signature): bool
    {
        $key = (string) config('services.paystack.secret_key');

        return $key !== '' && filled($signature) && hash_equals(hash_hmac('sha512', $body, $key), strtolower((string) $signature));
    }

    private function call(string $method, string $path, array $body = []): array
    {
        if (! self::configured()) {
            throw new RuntimeException('Paystack is not set up: PAYSTACK_SECRET_KEY is empty.');
        }

        try {
            $response = Http::withToken(config('services.paystack.secret_key'))
                ->acceptJson()->timeout(20)
                ->{$method}(rtrim(config('services.paystack.base_url'), '/').$path, $method === 'get' ? null : $body);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Paystack did not answer.', previous: $e); // callers expect this, not a crash
        }

        if (! $response->successful() || ! $response->json('status')) {
            throw new RuntimeException('Paystack said no: '.mb_substr((string) $response->json('message', $response->status()), 0, 120));
        }

        return (array) $response->json('data');
    }
}
