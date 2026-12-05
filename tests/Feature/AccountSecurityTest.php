<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Roadmap v3, J2: password again before dangerous actions, login lockout, sign out other devices. */
class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function organiser(): User
    {
        return User::where('role', 'organiser')->firstOrFail();
    }

    public function test_an_export_asks_for_the_password_then_starts_the_download_back_on_the_page(): void
    {
        $this->actingAs($this->organiser())
            ->from('/admin/results')
            ->get('/admin/handover.csv')
            ->assertRedirect('/confirm-password');
        $this->assertSame(0, AuditLog::where('action', 'export.handover')->count());

        $this->get('/confirm-password')->assertOk()->assertInertia(fn ($p) => $p->component('Auth/ConfirmPassword')->where('back', url('/admin/results')));
        $this->post('/confirm-password', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/confirm-password', ['password' => 'password'])
            ->assertRedirect(url('/admin/results'))
            ->assertSessionHas('download', url('/admin/handover.csv'));

        $this->get('/admin/handover.csv')->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'export.handover')->count());
    }

    public function test_the_confirmation_lasts_fifteen_minutes(): void
    {
        $this->actingAs($this->organiser())
            ->withSession(['auth.password_confirmed_at' => time() - 16 * 60])
            ->post('/admin/certificates/send')
            ->assertRedirect('/confirm-password');

        $this->withSession(['auth.password_confirmed_at' => time() - 14 * 60])
            ->post('/admin/certificates/send')
            ->assertRedirect();
        $this->assertSame(1, AuditLog::where('action', 'certificates.send')->count());
    }

    public function test_signing_in_counts_as_a_fresh_confirmation(): void
    {
        $this->post('/login', ['email' => $this->organiser()->email, 'password' => 'password'])->assertRedirect();
        $this->get('/admin/registrations/export')->assertOk();
    }

    public function test_twenty_wrong_passwords_lock_the_login_from_any_address(): void
    {
        $email = $this->organiser()->email;
        for ($i = 0; $i < 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($i % 5 + 1)])
                ->post('/login', ['email' => $email, 'password' => 'nope'.$i]);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.9.9'])
            ->post('/login', ['email' => $email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'This login is locked for 15 minutes after too many wrong passwords.']);
        $this->assertGuest();
    }

    public function test_sign_out_other_devices_ends_their_sessions_only(): void
    {
        $me = $this->organiser();
        $other = User::where('role', 'judge')->firstOrFail();
        DB::table('sessions')->insert([
            ['id' => 'phone-session', 'user_id' => $me->id, 'ip_address' => null, 'user_agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/120', 'payload' => '', 'last_activity' => time() - 60],
            ['id' => 'judge-session', 'user_id' => $other->id, 'ip_address' => null, 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()],
        ]);
        $token = $me->remember_token;

        $this->actingAs($me)->get('/account')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Account/Show')->where('others.0.device', 'Chrome on Android'));

        $this->confirmed()->actingAs($me)->post('/account/sign-out-others')->assertRedirect();

        $this->assertDatabaseMissing('sessions', ['id' => 'phone-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'judge-session']);
        $this->assertNotSame($token, $me->fresh()->remember_token);
        $this->assertSame(1, AuditLog::where('action', 'account.sign_out_others')->sole()->meta['sessions']);
    }

    public function test_every_staff_role_has_an_account_page(): void
    {
        foreach (['organiser', 'safeguarding_lead', 'judge', 'mentor'] as $role) {
            $this->actingAs(User::where('role', $role)->firstOrFail())->get('/account')->assertOk();
        }
        $this->get('/confirm-password')->assertRedirect('/account');
    }
}
