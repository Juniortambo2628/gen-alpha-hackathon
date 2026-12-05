<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Roadmap v3, J3: two-step sign-in with an authenticator app. */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function user(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    private function code(User $user, int $offset = 0): string
    {
        $g = new Google2FA;

        return $g->oathTotp($user->fresh()->two_factor_secret, $g->getTimestamp() + $offset);
    }

    /** Sets it up through the account page and returns the recovery codes. */
    private function enable(User $user): array
    {
        $this->confirmed()->actingAs($user)->post('/account/two-factor')->assertRedirect('/account');
        $this->actingAs($user)->get('/account')->assertInertia(fn ($p) => $p->where('twoFactor.pending', true)->whereType('twoFactor.qr', 'string'));
        $res = $this->actingAs($user)->post('/account/two-factor/confirm', ['code' => $this->code($user)])->assertRedirect('/account');

        return $res->getSession()->get('recovery_codes');
    }

    public function test_setting_it_up_needs_a_code_from_the_app_and_gives_recovery_codes(): void
    {
        $judge = $this->user('judge');
        $this->confirmed()->actingAs($judge)->post('/account/two-factor');
        $this->actingAs($judge)->post('/account/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($judge->fresh()->hasTwoFactor());

        $codes = $this->actingAs($judge)->post('/account/two-factor/confirm', ['code' => $this->code($judge)])->getSession()->get('recovery_codes');
        $this->assertCount(8, $codes);
        $this->assertTrue($judge->fresh()->hasTwoFactor());

        $raw = DB::table('users')->where('id', $judge->id)->first();
        $this->assertNotSame($judge->fresh()->two_factor_secret, $raw->two_factor_secret, 'secret stored encrypted');
        $this->assertStringNotContainsString($codes[0], (string) $raw->two_factor_recovery_codes);
        $this->assertSame('on', AuditLog::where('action', 'account.two_factor')->sole()->meta['result']);
    }

    public function test_signing_in_asks_for_the_code_after_the_password(): void
    {
        $judge = $this->user('judge');
        $this->enable($judge);
        auth()->logout();
        $this->flushSession();

        $this->post('/login', ['email' => $judge->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
        $this->get('/judge')->assertRedirect('/login');

        $this->post('/two-factor-challenge', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/two-factor-challenge', ['code' => $this->code($judge, 1)])->assertRedirect();
        $this->assertAuthenticatedAs($judge);
    }

    public function test_a_code_works_only_once(): void
    {
        $judge = $this->user('judge');
        $this->enable($judge);
        $code = $this->code($judge, 1);
        foreach ([true, false] as $works) {
            auth()->logout();
            $this->flushSession();
            $this->post('/login', ['email' => $judge->email, 'password' => 'password']);
            $res = $this->post('/two-factor-challenge', ['code' => $code]);
            $works ? $res->assertSessionHasNoErrors() : $res->assertSessionHasErrors('code');
        }
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        $judge = $this->user('judge');
        $codes = $this->enable($judge);
        foreach ([true, false] as $works) {
            auth()->logout();
            $this->flushSession();
            $this->post('/login', ['email' => $judge->email, 'password' => 'password']);
            $res = $this->post('/two-factor-challenge', ['code' => strtolower($codes[0])]);
            $works ? $res->assertSessionHasNoErrors() : $res->assertSessionHasErrors('code');
        }
        $this->assertCount(7, $judge->fresh()->two_factor_recovery_codes);
    }

    public function test_the_challenge_expires_after_five_minutes(): void
    {
        $judge = $this->user('judge');
        $this->enable($judge);
        auth()->logout();
        $this->flushSession();
        $this->post('/login', ['email' => $judge->email, 'password' => 'password']);
        $this->travel(6)->minutes();
        $this->post('/two-factor-challenge', ['code' => $this->code($judge)])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_organisers_must_set_it_up_before_the_dashboard_opens(): void
    {
        config(['genalpha.require_two_factor' => true]);
        $organiser = $this->user('organiser');
        $this->actingAs($organiser)->get('/admin')->assertRedirect('/account');
        $this->actingAs($this->user('safeguarding_lead'))->get('/admin/safeguarding')->assertRedirect('/account');
        // Judges and mentors need it too (every staff login).
        $this->actingAs($this->user('judge'))->get('/judge')->assertRedirect('/account');

        $this->enable($organiser);
        $this->actingAs($organiser)->get('/admin')->assertOk();
    }

    public function test_an_organiser_resets_a_lost_phone_from_the_staff_page(): void
    {
        $judge = $this->user('judge');
        $this->enable($judge);
        DB::table('sessions')->insert(['id' => 'judge-phone', 'user_id' => $judge->id, 'ip_address' => null, 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->user('organiser'))->get('/admin/staff')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/Staff')->where('rows', fn ($rows) => collect($rows)->firstWhere('id', $judge->id)['twoFactor'] === true));
        $this->actingAs($this->user('judge'))->get('/admin/staff')->assertForbidden();
        $this->confirmed()->actingAs($this->user('organiser'))->post("/admin/staff/{$judge->id}/reset-two-factor")->assertRedirect();

        $this->assertFalse($judge->fresh()->hasTwoFactor());
        $this->assertDatabaseMissing('sessions', ['id' => 'judge-phone']);
        $this->assertSame(1, AuditLog::where('action', 'staff.two_factor_reset')->count());
    }

    public function test_the_server_command_resets_it_too(): void
    {
        $judge = $this->user('judge');
        $this->enable($judge);
        $this->artisan('genalpha:reset-two-factor', ['email' => $judge->email])->assertSuccessful();
        $this->assertFalse($judge->fresh()->hasTwoFactor());
    }
}
