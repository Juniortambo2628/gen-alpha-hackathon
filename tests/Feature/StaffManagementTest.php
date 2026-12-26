<?php

namespace Tests\Feature;

use App\Models\OutboundMessage;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** DECISIONS 89: staff logins are added and managed from the Staff accounts page. */
class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function as(string $role)
    {
        $user = User::withRole($role)->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    /** The set-password link from the newest staff email actually sent (the Messages log never keeps it). */
    private function linkFor(string $email): string
    {
        $mail = collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage())
            ->filter(fn ($m) => $m->getTo()[0]->getAddress() === $email)->last();
        preg_match('#https?://\S+/staff/welcome/\S+#', $mail->getTextBody(), $m);

        return $m[0];
    }

    public function test_an_organiser_adds_a_judge_who_sets_a_password_and_signs_in(): void
    {
        $this->as('organiser')->post('/admin/staff', ['name' => 'Wanjiku Judge', 'email' => 'Wanjiku.J@Gmail.com', 'role' => 'judge'])
            ->assertRedirect()->assertSessionHas('success');

        $user = User::where('email', 'wanjiku.j@gmail.com')->sole();
        $this->assertSame('judge', $user->role);
        $this->assertNull($user->email_verified_at);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'staff.added')->count());
        $logged = OutboundMessage::where('purpose', 'staff_invite')->sole()->body;
        $this->assertStringNotContainsString('/staff/welcome/', $logged, 'The Messages log never keeps a usable set-password link');

        auth()->logout();
        $url = $this->linkFor('wanjiku.j@gmail.com');
        $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->component('Auth/SetPassword')->where('email', 'wanjiku.j@gmail.com'));

        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->post('/staff/welcome', ['token' => $token, 'email' => 'wanjiku.j@gmail.com', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->post('/staff/welcome', ['token' => $token, 'email' => 'wanjiku.j@gmail.com', 'password' => 'a-long-new-password', 'password_confirmation' => 'a-long-new-password'])
            ->assertRedirect('/login');

        $user->refresh();
        $this->assertTrue(Hash::check('a-long-new-password', $user->password));
        $this->assertNotNull($user->email_verified_at, 'Opening the emailed link confirms the address');

        // The link works once.
        $this->post('/staff/welcome', ['token' => $token, 'email' => 'wanjiku.j@gmail.com', 'password' => 'another-long-password', 'password_confirmation' => 'another-long-password'])
            ->assertSessionHasErrors('password');

        $this->post('/login', ['email' => 'wanjiku.j@gmail.com', 'password' => 'a-long-new-password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_duplicate_emails_and_unknown_roles_are_refused(): void
    {
        $existing = User::withRole('judge')->first();
        $this->as('organiser')->post('/admin/staff', ['name' => 'X', 'email' => $existing->email, 'role' => 'judge'])->assertSessionHasErrors('email');
        $this->as('organiser')->post('/admin/staff', ['name' => 'X', 'email' => 'x@gmail.com', 'role' => 'teen'])->assertSessionHasErrors('role');
    }

    public function test_only_the_safeguarding_lead_grants_or_manages_the_safeguarding_lead_role(): void
    {
        User::withRole('safeguarding_lead')->first()->forceFill(['email_verified_at' => now()])->save(); // signed up, so the role is taken
        $this->as('organiser')->post('/admin/staff', ['name' => 'X', 'email' => 'x@gmail.com', 'role' => 'safeguarding_lead'])->assertForbidden();
        $judge = User::withRole('judge')->first();
        $this->as('organiser')->put("/admin/staff/{$judge->id}", ['name' => $judge->name, 'role' => 'safeguarding_lead'])->assertForbidden();
        $lead = User::withRole('safeguarding_lead')->first();
        $this->as('organiser')->post("/admin/staff/{$lead->id}/disable")->assertForbidden();
        $this->assertNull($lead->fresh()->disabled_at);

        $this->as('organiser')->get('/admin/staff')->assertInertia(fn ($p) => $p
            ->where('roles', fn ($r) => ! collect($r)->pluck('value')->contains('safeguarding_lead')));

        $this->as('safeguarding_lead')->post('/admin/staff', ['name' => 'Second Lead', 'email' => 'lead2@gmail.com', 'role' => 'safeguarding_lead'])->assertSessionHas('success');
        $this->assertSame('safeguarding_lead', User::where('email', 'lead2@gmail.com')->first()?->role);
    }

    public function test_judges_and_mentors_cannot_manage_staff_and_nobody_changes_their_own_login(): void
    {
        foreach (['judge', 'mentor'] as $role) {
            $this->as($role)->post('/admin/staff', ['name' => 'X', 'email' => 'x@gmail.com', 'role' => 'organiser'])->assertForbidden();
        }
        $me = User::withRole('organiser')->first();
        $this->as('organiser')->put("/admin/staff/{$me->id}", ['name' => $me->name, 'role' => 'judge'])->assertForbidden();
        $this->as('organiser')->post("/admin/staff/{$me->id}/disable")->assertForbidden();
        $this->assertSame('organiser', $me->fresh()->role);
    }

    public function test_a_switched_off_login_is_signed_out_and_cannot_sign_in_until_switched_back_on(): void
    {
        $judge = User::withRole('judge')->first();
        $judge->forceFill(['password' => Hash::make('judge-password-1'), 'email_verified_at' => now()])->save();

        $this->as('organiser')->post("/admin/staff/{$judge->id}/disable")->assertSessionHas('success');
        $this->assertNotNull($judge->fresh()->disabled_at);

        // An open session on another device is ended on its next request.
        $this->actingAs($judge->fresh())->get('/judge')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', ['email' => $judge->email, 'password' => 'judge-password-1'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->as('organiser')->post("/admin/staff/{$judge->id}/enable");
        auth()->logout();
        $this->post('/login', ['email' => $judge->email, 'password' => 'judge-password-1'])->assertRedirect();
        $this->assertAuthenticatedAs($judge->fresh());
    }

    public function test_a_role_change_signs_them_out_and_is_audited(): void
    {
        $mentor = User::withRole('mentor')->first();
        DB::table('sessions')->insert(['id' => 'mentor-session', 'user_id' => $mentor->id, 'payload' => '', 'last_activity' => time()]);

        $this->as('organiser')->put("/admin/staff/{$mentor->id}", ['name' => 'Renamed Mentor', 'role' => 'judge'])->assertSessionHas('success');
        $this->assertSame(['Renamed Mentor', 'judge'], [$mentor->fresh()->name, $mentor->fresh()->role]);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $mentor->id)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'staff.role_changed')->count());
    }

    public function test_staff_changes_ask_for_the_password_again(): void
    {
        $organiser = User::withRole('organiser')->first();
        $organiser->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($organiser)->withSession(['auth.password_confirmed_at' => time() - 3600])
            ->post('/admin/staff', ['name' => 'X', 'email' => 'x@gmail.com', 'role' => 'judge'])
            ->assertRedirect('/confirm-password');
        $this->assertSame(0, User::where('email', 'x@gmail.com')->count());
    }
}
