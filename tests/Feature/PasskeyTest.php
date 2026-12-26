<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\OldPasskeys;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Roadmap v3, J4: passkeys. A passkey sign-in counts as two-step sign-in. */
class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function user(string $role): User
    {
        return User::withRole($role)->firstOrFail();
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** A device's own key pair, and its passkey for this person as the old package kept it (DECISIONS 138). */
    private function oldPasskey(User $user, array $with = [], array $kind = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']): array
    {
        $key = openssl_pkey_new($kind);
        $device = ['key' => $key, 'id' => self::b64(random_bytes(32)), 'handle' => bin2hex(random_bytes(16))];
        DB::table('webauthn_credentials')->insert($with + [
            'id' => $device['id'], 'authenticatable_type' => User::class, 'authenticatable_id' => $user->id,
            'user_id' => $device['handle'], 'alias' => 'My phone', 'counter' => 0, 'rp_id' => 'localhost', 'origin' => 'http://localhost',
            'aaguid' => (string) Str::uuid(), 'public_key' => Crypt::encryptString(openssl_pkey_get_details($key)['key']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $device;
    }

    private function passkey(User $user, string $name = 'My phone'): array
    {
        $device = $this->oldPasskey($user, ['alias' => $name]);
        OldPasskeys::copy();

        return $device;
    }

    /** What the browser sends after the fingerprint or face check, signed by the device's key. */
    private function answer(array $device, array $with = []): array
    {
        $with += ['origin' => 'http://localhost', 'flags' => 0x05, 'counter' => 0, 'challenge' => null];
        $challenge = $with['challenge'] ?? $this->postJson('/passkeys/login/options')->assertOk()->json('challenge');
        $client = json_encode(['type' => 'webauthn.get', 'challenge' => $challenge, 'origin' => $with['origin'], 'crossOrigin' => false]);
        $data = hash('sha256', 'localhost', true).chr($with['flags']).pack('N', $with['counter']);
        openssl_sign($data.hash('sha256', $client, true), $signature, $device['key'], OPENSSL_ALGO_SHA256);

        return ['credential' => ['id' => $device['id'], 'rawId' => $device['id'], 'type' => 'public-key', 'clientExtensionResults' => [], 'response' => [
            'authenticatorData' => self::b64($data), 'clientDataJSON' => self::b64($client), 'signature' => self::b64($signature), 'userHandle' => $device['handle'],
        ]]];
    }

    public function test_the_sign_in_prompt_gets_a_challenge_without_an_email(): void
    {
        $this->postJson('/passkeys/login/options')->assertOk()->assertJsonStructure(['challenge', 'timeout']);
    }

    public function test_a_passkey_signs_in_and_counts_as_two_step(): void
    {
        config(['genalpha.require_two_factor' => true]);
        $organiser = $this->user('organiser');
        $device = $this->passkey($organiser);

        $this->postJson('/passkeys/login', $this->answer($device))->assertOk()->assertJson(['redirect' => route($organiser->homeRoute())]);
        $this->assertAuthenticatedAs($organiser);
        // No authenticator app, yet the dashboard opens: the passkey was the second step.
        $this->get('/admin')->assertOk();
        $this->assertTrue(AuditLog::where('action', 'auth.passkey')->where('user_id', $organiser->id)->exists());
    }

    public function test_an_rsa_passkey_from_windows_signs_in_too(): void
    {
        $judge = $this->user('judge');
        $device = $this->oldPasskey($judge, [], ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        OldPasskeys::copy();

        $this->postJson('/passkeys/login', $this->answer($device))->assertOk();
        $this->assertAuthenticatedAs($judge);
        $this->assertNotNull($judge->passkeys()->sole()->last_used_at);
    }

    public function test_an_answer_that_is_not_right_does_not_sign_in(): void
    {
        $device = $this->passkey($this->user('judge'));
        $other = $this->passkey($this->user('mentor'));
        $used = $this->answer($device);
        $this->postJson('/passkeys/login', $used)->assertOk();
        $this->post('/logout');

        $wrong = [
            'used before' => $used,
            'another device\'s key' => $this->answer(['key' => $other['key']] + $device),
            'another person\'s handle' => $this->answer(['handle' => $other['handle']] + $device),
            'a copy of the site' => $this->answer($device, ['origin' => 'https://example.org']),
            'no fingerprint, face or PIN' => $this->answer($device, ['flags' => 0x01]),
            'an old question' => $this->answer($device, ['challenge' => self::b64(random_bytes(32))]),
            'an unknown passkey' => $this->answer(['id' => self::b64(random_bytes(32))] + $device),
        ];
        foreach ($wrong as $why => $answer) {
            if ($why !== 'used before') {
                $this->travel(2)->minutes(); // past the limit on wrong answers
            }
            $this->postJson('/passkeys/login', $answer)->assertStatus(422);
            $this->assertGuest();
        }
    }

    public function test_a_copied_passkey_whose_counter_goes_back_is_refused(): void
    {
        $device = $this->passkey($this->user('judge'));
        $this->postJson('/passkeys/login', $this->answer($device, ['counter' => 5]))->assertOk();
        $this->post('/logout');
        $this->postJson('/passkeys/login', $this->answer($device, ['counter' => 4]))->assertStatus(422);
        $this->assertGuest();
    }

    public function test_a_login_that_is_switched_off_stays_out(): void
    {
        $judge = $this->user('judge');
        $device = $this->passkey($judge);
        $judge->forceFill(['disabled_at' => now()])->save();
        $this->postJson('/passkeys/login', $this->answer($device))->assertStatus(422);
        $this->assertGuest();
    }

    public function test_old_passkeys_are_carried_over_once_and_the_unreadable_ones_left_out(): void
    {
        $judge = $this->user('judge');
        $this->oldPasskey($judge, ['alias' => null, 'transports' => '["internal"]']);
        $this->oldPasskey($judge, ['public_key' => 'not encrypted by this site']);
        $this->oldPasskey($judge, ['disabled_at' => now()]);
        $this->oldPasskey($judge, ['authenticatable_id' => 999999]);

        $this->assertSame(['copied' => 1, 'skipped' => 1], OldPasskeys::copy());
        $this->assertSame(['copied' => 0, 'skipped' => 1], OldPasskeys::copy());
        $this->assertSame('Passkey', $judge->passkeys()->sole()->name);
        $this->assertSame(['internal'], $judge->passkeys()->sole()->credential['transports']);
    }

    public function test_a_password_sign_in_is_not_two_step_just_because_a_passkey_exists(): void
    {
        config(['genalpha.require_two_factor' => true]);
        $organiser = $this->user('organiser');
        $this->passkey($organiser);

        $this->actingAs($organiser)->get('/admin')->assertRedirect('/account');
    }

    public function test_a_passkey_skips_the_authenticator_code(): void
    {
        $organiser = $this->user('organiser');
        $organiser->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => []])->save();
        $device = $this->passkey($organiser);

        $this->postJson('/passkeys/login', $this->answer($device))->assertOk();
        $this->assertAuthenticatedAs($organiser);
    }

    public function test_adding_a_passkey_needs_a_recent_password(): void
    {
        $judge = $this->user('judge');
        $this->actingAs($judge)->postJson('/account/passkeys/options')->assertStatus(423)->assertJson(['confirm' => route('password.confirm')]);
        $this->confirmed()->actingAs($judge)->postJson('/account/passkeys/options')->assertOk()->assertJsonStructure(['challenge', 'rp', 'user']);
        $this->post('/logout');
        $this->postJson('/account/passkeys/options')->assertUnauthorized();
    }

    public function test_the_account_page_lists_only_your_passkeys(): void
    {
        $judge = $this->user('judge');
        $this->passkey($judge, 'Laptop');
        $this->passkey($this->user('mentor'), 'Someone else');

        $this->actingAs($judge)->get('/account')->assertInertia(fn ($p) => $p->has('passkeys', 1)->where('passkeys.0.name', 'Laptop'));
    }

    public function test_you_can_remove_only_your_own_passkey(): void
    {
        $judge = $this->user('judge');
        $this->passkey($judge);
        $this->passkey($this->user('mentor'));
        $mine = $judge->passkeys()->sole()->id;
        $theirs = $this->user('mentor')->passkeys()->sole()->id;

        $this->confirmed()->actingAs($judge)->delete("/account/passkeys/{$theirs}")->assertNotFound();
        $this->confirmed()->actingAs($judge)->delete("/account/passkeys/{$mine}")->assertRedirect();
        $this->assertFalse($judge->fresh()->hasPasskey());
        $this->assertTrue($this->user('mentor')->hasPasskey());
        $this->assertTrue(AuditLog::where('action', 'account.passkey')->exists());
    }

    public function test_an_organiser_reset_removes_passkeys_too(): void
    {
        $judge = $this->user('judge');
        $this->passkey($judge);

        $this->confirmed()->actingAs($this->user('organiser'))->post("/admin/staff/{$judge->id}/reset-two-factor")->assertRedirect();
        $this->assertFalse($judge->fresh()->hasPasskey());
    }

    public function test_passwords_still_sign_in(): void
    {
        $this->post('/login', ['email' => $this->user('judge')->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticated();
    }
}
