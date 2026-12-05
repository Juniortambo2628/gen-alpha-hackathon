<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laragear\WebAuthn\Auth\WebAuthnUserProvider;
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

    protected function tearDown(): void
    {
        WebAuthnUserProvider::$validateUsing = null;
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    private function passkey(User $user, string $alias = 'My phone'): string
    {
        $id = Str::random(40);
        $user->makeWebAuthnCredential([
            'id' => $id,
            'user_id' => (string) Str::uuid(),
            'alias' => $alias,
            'counter' => 0,
            'rp_id' => 'localhost',
            'origin' => 'http://localhost',
            'aaguid' => (string) Str::uuid(),
            'public_key' => 'test-key',
            'attestation_format' => 'none',
        ])->save();

        return $id;
    }

    /** What the browser sends back after the fingerprint or face check. The signature check is faked. */
    private function answer(string $id): array
    {
        return ['id' => $id, 'rawId' => $id, 'type' => 'public-key', 'response' => [
            'authenticatorData' => 'x', 'clientDataJSON' => 'x', 'signature' => 'x', 'userHandle' => null,
        ]];
    }

    public function test_the_sign_in_prompt_gets_a_challenge_without_an_email(): void
    {
        $this->postJson('/passkeys/login/options')->assertOk()->assertJsonStructure(['challenge', 'timeout']);
    }

    public function test_a_passkey_signs_in_and_counts_as_two_step(): void
    {
        config(['genalpha.require_two_factor' => true]);
        $organiser = $this->user('organiser');
        $id = $this->passkey($organiser);
        WebAuthnUserProvider::$validateUsing = fn () => true;

        $this->postJson('/passkeys/login', $this->answer($id))->assertOk()->assertJson(['redirect' => route($organiser->homeRoute())]);
        $this->assertAuthenticatedAs($organiser);
        // No authenticator app, yet the dashboard opens: the passkey was the second step.
        $this->get('/admin')->assertOk();
        $this->assertTrue(AuditLog::where('action', 'auth.passkey')->where('user_id', $organiser->id)->exists());
    }

    public function test_a_passkey_that_fails_the_check_does_not_sign_in(): void
    {
        $id = $this->passkey($this->user('judge'));
        WebAuthnUserProvider::$validateUsing = fn () => false;

        $this->postJson('/passkeys/login', $this->answer($id))->assertStatus(422);
        $this->assertGuest();
    }

    public function test_an_unknown_or_removed_passkey_does_not_sign_in(): void
    {
        WebAuthnUserProvider::$validateUsing = fn () => true;
        $this->postJson('/passkeys/login', $this->answer('nobody'))->assertStatus(422);
        $this->assertGuest();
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
        $id = $this->passkey($organiser);
        WebAuthnUserProvider::$validateUsing = fn () => true;

        $this->postJson('/passkeys/login', $this->answer($id))->assertOk();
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
        $mine = $this->passkey($judge);
        $theirs = $this->passkey($this->user('mentor'));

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
