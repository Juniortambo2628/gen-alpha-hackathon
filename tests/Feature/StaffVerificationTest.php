<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Roadmap v3, J3: every staff login confirms its email, then sets up two-step sign-in. */
class StaffVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function link(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
    }

    public function test_every_staff_page_waits_for_the_email_check(): void
    {
        foreach (['organiser' => '/admin', 'safeguarding_lead' => '/admin/safeguarding', 'judge' => '/judge', 'mentor' => '/mentor'] as $role => $page) {
            $user = User::factory()->unverified()->create(['role' => $role]);
            $this->actingAs($user)->get($page)->assertRedirect('/email/verify');
            $this->actingAs($user)->get('/account')->assertRedirect('/email/verify');
        }
    }

    public function test_the_first_visit_sends_the_link_once_and_masks_the_address(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['role' => 'judge', 'email' => 'wanjiku@example.org']);
        $this->actingAs($user)->get('/email/verify')
            ->assertInertia(fn ($p) => $p->component('Auth/VerifyEmail')->where('email', 'w•••@example.org'));
        $this->actingAs($user)->get('/email/verify')->assertOk();
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);

        $this->actingAs($user)->post('/email/verify')->assertRedirect();
        Notification::assertSentToTimes($user, VerifyEmail::class, 2);
    }

    /** DECISIONS 110: password plus the link from the inbox are two steps, so the toolkit opens. */
    public function test_the_link_confirms_the_email_and_opens_the_toolkit_when_email_codes_are_on(): void
    {
        config(['genalpha.require_two_factor' => true, 'genalpha.two_factor_email' => true]);
        $user = User::factory()->unverified()->create(['role' => 'mentor']);
        $this->actingAs($user)->get($this->link($user))->assertRedirect('/my-day');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertTrue(session('auth.strong'));
        $this->actingAs($user->fresh())->get('/mentor')->assertSuccessful();
    }

    public function test_the_link_confirms_the_email_then_asks_for_two_step_sign_in(): void
    {
        config(['genalpha.require_two_factor' => true, 'genalpha.two_factor_email' => false]);
        $user = User::factory()->unverified()->create(['role' => 'mentor']);
        $this->actingAs($user)->get($this->link($user))->assertRedirect('/account');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertTrue(AuditLog::where('action', 'auth.email_verified')->exists());
        // Now the account page opens, but the toolkit waits for two-step sign-in.
        $this->actingAs($user->fresh())->get('/account')->assertOk();
        $this->actingAs($user->fresh())->get('/mentor')->assertRedirect('/account');
    }

    public function test_a_link_for_someone_else_or_unsigned_does_nothing(): void
    {
        $a = User::factory()->unverified()->create(['role' => 'judge']);
        $b = User::factory()->unverified()->create(['role' => 'judge']);
        $this->actingAs($b)->get($this->link($a))->assertForbidden();
        $this->actingAs($a)->get("/email/verify/{$a->id}/".sha1($a->email))->assertForbidden();
        $this->assertFalse($a->fresh()->hasVerifiedEmail());
        $this->assertFalse($b->fresh()->hasVerifiedEmail());
    }

    public function test_two_step_sign_in_is_required_for_judges_and_mentors_too(): void
    {
        config(['genalpha.require_two_factor' => true]);
        foreach (['judge' => '/judge', 'mentor' => '/mentor', 'organiser' => '/admin'] as $role => $page) {
            $user = User::factory()->create(['role' => $role]);
            $this->assertTrue($user->needsTwoFactor());
            $this->actingAs($user)->get($page)->assertRedirect('/account');
        }
    }

    public function test_the_server_command_confirms_an_email_by_hand(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'judge', 'email' => 'judge2@example.org']);
        $this->artisan('genalpha:verify-staff', ['email' => 'JUDGE2@example.org'])->assertSuccessful();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->artisan('genalpha:verify-staff', ['email' => 'nobody@example.org'])->assertFailed();
    }

    public function test_the_switch_turns_the_email_check_off(): void
    {
        config(['genalpha.require_email_verification' => false]);
        $user = User::factory()->unverified()->create(['role' => 'organiser']);
        $this->actingAs($user)->get('/admin')->assertOk();
    }

    public function test_the_mail_test_command_sends_one_email(): void
    {
        Mail::fake();
        $this->artisan('genalpha:mail-test', ['to' => 'someone@example.org'])->assertSuccessful();
        $this->artisan('genalpha:mail-test', ['to' => 'not-an-email'])->assertFailed();
    }
}
