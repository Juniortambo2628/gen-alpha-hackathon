<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TwoFactor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

/** Roadmap v3, J5: Google sign-in, for emails already on the staff list. */
class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function keys(): void
    {
        config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret']);
    }

    private function googleReturns(string $email, bool $verified = true): void
    {
        $user = (new GoogleUser)->setRaw(['email' => $email, 'email_verified' => $verified])->map(['email' => $email, 'id' => '1']);
        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->andReturn($user);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_the_button_and_routes_stay_off_without_keys(): void
    {
        $this->get('/login')->assertInertia(fn ($p) => $p->where('google', false));
        $this->get('/auth/google')->assertNotFound();
        $this->keys();
        $this->get('/login')->assertInertia(fn ($p) => $p->where('google', true));
    }

    public function test_a_staff_email_signs_in_but_still_needs_the_password_for_exports(): void
    {
        $this->keys();
        $organiser = User::where('role', 'organiser')->first();
        $this->googleReturns(strtoupper($organiser->email));

        $this->get('/auth/google/callback')->assertRedirect();
        $this->assertAuthenticatedAs($organiser);
        $this->get('/admin/registrations/export')->assertRedirect('/confirm-password');
    }

    public function test_an_email_not_on_the_staff_list_is_turned_away(): void
    {
        $this->keys();
        $this->googleReturns('stranger@example.org');
        $this->get('/auth/google/callback')->assertRedirect('/login')->assertSessionHasErrors('google');
        $this->assertGuest();
    }

    public function test_an_unverified_google_email_is_turned_away(): void
    {
        $this->keys();
        $this->googleReturns(User::where('role', 'judge')->first()->email, verified: false);
        $this->get('/auth/google/callback')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_two_step_sign_in_still_applies_after_google(): void
    {
        $this->keys();
        $judge = User::where('role', 'judge')->first();
        app(TwoFactor::class)->begin($judge);
        $judge->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => ['AAAAA-BBBBB']])->save();
        $this->googleReturns($judge->email);

        $this->get('/auth/google/callback')->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
        $this->post('/two-factor-challenge', ['code' => 'AAAAA-BBBBB'])->assertRedirect();
        $this->assertAuthenticatedAs($judge);
    }

    public function test_a_failed_return_trip_says_why_on_the_sign_in_page_and_logs_it(): void
    {
        $this->keys();
        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->andThrow(new \Laravel\Socialite\Two\InvalidStateException);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
        \Illuminate\Support\Facades\Log::spy();

        $this->get('/auth/google/callback')->assertRedirect('/login')->assertSessionHasErrors('google');
        $this->assertGuest();
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->withArgs(fn ($msg) => $msg === 'Google sign-in failed')->once();
        // The page receives it as a page error, which Login.jsx shows above the form.
        $this->get('/login')->assertInertia(fn ($p) => $p->where('errors.google', fn ($m) => str_contains($m, 'another tab')));
    }
}
