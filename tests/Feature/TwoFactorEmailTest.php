<?php

namespace Tests\Feature;

use App\Models\OutboundMessage;
use App\Models\User;
use App\Services\TwoFactor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** DECISIONS 110: a code by email is one of three second steps (app, email, passkey). */
class TwoFactorEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['genalpha.require_two_factor' => true, 'genalpha.two_factor_email' => true]);
    }

    private function judge(): User
    {
        $judge = User::withRole('judge')->firstOrFail();
        $judge->forceFill(['email_verified_at' => now(), 'two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();

        return $judge->fresh();
    }

    /** The newest code emailed, read from the test mailer (the outbound log never holds it). */
    private function lastCode(): ?string
    {
        $sent = app('mail.manager')->mailer()->getSymfonyTransport()->messages();
        $last = $sent->last();
        if (! $last || ! preg_match('/(\d{6})$/', (string) $last->getOriginalMessage()->getSubject(), $m)) {
            return null;
        }

        return $m[1];
    }

    private function signIn(User $user): void
    {
        auth()->logout();
        $this->flushSession();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
    }

    public function test_a_code_is_emailed_at_sign_in_and_the_log_does_not_keep_it(): void
    {
        $judge = $this->judge();
        $this->signIn($judge);
        $code = $this->lastCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $code);

        $log = OutboundMessage::where('purpose', 'two_factor_code')->sole();
        $this->assertStringNotContainsString($code, $log->body);

        $this->get('/two-factor-challenge')->assertInertia(fn ($p) => $p
            ->component('Auth/TwoFactorChallenge')
            ->where('method', 'email')
            ->where('emailSent', true)
            ->where('methods', ['email'])
            ->where('minutes', 10));
    }

    public function test_the_right_code_signs_in_once_and_counts_as_two_step(): void
    {
        $judge = $this->judge();
        $this->signIn($judge);
        $code = $this->lastCode();

        $this->post('/two-factor-challenge', ['code' => '000000', 'method' => 'email'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/two-factor-challenge', ['code' => $code, 'method' => 'email'])->assertRedirect();
        $this->assertAuthenticatedAs($judge);
        $this->assertTrue(session('auth.strong'));
        $this->get('/judge')->assertOk();

        // The same code does not work a second time.
        auth()->logout();
        $this->flushSession();
        $this->post('/login', ['email' => $judge->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['code' => $code, 'method' => 'email'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_code_runs_out_after_ten_minutes(): void
    {
        $judge = $this->judge();
        $this->signIn($judge);
        $code = $this->lastCode();
        $this->travel(9)->minutes();
        // Still within the sign-in window, but a fresh code is needed after 10 minutes.
        $this->post('/two-factor-challenge/email')->assertRedirect('/two-factor-challenge');
        $newer = $this->lastCode();
        $this->post('/two-factor-challenge', ['code' => $code === $newer ? '000000' : $code, 'method' => 'email'])->assertSessionHasErrors('code');

        $this->travel(2)->minutes();
        $this->post('/two-factor-challenge', ['code' => $newer, 'method' => 'email'])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_sending_again_is_limited(): void
    {
        $judge = $this->judge();
        $this->signIn($judge); // 1
        foreach (range(2, 5) as $i) {
            $this->post('/two-factor-challenge/email')->assertSessionHasNoErrors();
        }
        $this->post('/two-factor-challenge/email')->assertSessionHasErrors('code');
        $this->assertSame(5, OutboundMessage::where('purpose', 'two_factor_code')->count());
    }

    public function test_sending_needs_a_sign_in_in_progress(): void
    {
        $this->post('/two-factor-challenge/email')->assertRedirect('/login');
        $this->assertSame(0, OutboundMessage::where('purpose', 'two_factor_code')->count());
    }

    public function test_the_app_still_works_and_is_offered_first(): void
    {
        $judge = $this->judge();
        app(TwoFactor::class)->begin($judge);
        $g = new Google2FA;
        app(TwoFactor::class)->confirm($judge->fresh(), $g->getCurrentOtp($judge->fresh()->two_factor_secret));

        $this->signIn($judge->fresh());
        $this->assertSame(0, OutboundMessage::where('purpose', 'two_factor_code')->count(), 'no email until asked for');
        $this->get('/two-factor-challenge')->assertInertia(fn ($p) => $p->where('method', 'app')->where('methods', ['app', 'email'])->where('recovery', true));
        $this->post('/two-factor-challenge/email')->assertSessionHasNoErrors();
        $this->post('/two-factor-challenge', ['code' => $this->lastCode(), 'method' => 'email'])->assertRedirect();
        $this->assertAuthenticatedAs($judge);
    }

    public function test_a_confirmed_email_opens_the_dashboard_without_an_app(): void
    {
        $judge = $this->judge();
        // A plain session (as after a password with no second step) is sent to sign in again for a code.
        $this->actingAs($judge)->get('/judge')->assertRedirect('/account');
        $this->actingAs($judge)->withSession(['auth.strong' => true])->get('/judge')->assertOk();
        $this->actingAs($judge)->get('/account')->assertInertia(fn ($p) => $p->where('twoFactor.email', true)->whereType('twoFactor.maskedEmail', 'string'));
    }

    public function test_an_unconfirmed_email_cannot_get_codes(): void
    {
        $judge = $this->judge();
        $judge->forceFill(['email_verified_at' => null])->save();
        $this->assertSame([], $judge->fresh()->secondSteps());
        $this->assertFalse($judge->fresh()->canUseEmailCode());
    }

    public function test_email_codes_can_be_switched_off(): void
    {
        config(['genalpha.two_factor_email' => false]);
        $judge = $this->judge();
        $this->post('/login', ['email' => $judge->email, 'password' => 'password'])->assertRedirect();
        $this->assertSame(0, OutboundMessage::where('purpose', 'two_factor_code')->count());
        $this->actingAs($judge)->get('/judge')->assertRedirect('/account');
        $this->actingAs($judge)->get('/account')->assertInertia(fn ($p) => $p->where('twoFactor.email', false));
    }
}
