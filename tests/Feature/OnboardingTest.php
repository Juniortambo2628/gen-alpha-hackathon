<?php

namespace Tests\Feature;

use App\Models\OutboundMessage;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** DECISIONS 92: mentors and judges are added as a list, then sent an onboarding email by an organiser. */
class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function asOrganiser()
    {
        $user = User::where('role', 'organiser')->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_a_list_adds_mentors_and_judges_with_their_panel_without_emailing_anyone(): void
    {
        $existing = User::where('role', 'mentor')->first()->email;
        $rows = "Name,Email,Role,Panel\n"
            ."Ada Example, Ada@Example.org, judge, law\n"
            ."\"Ben, Example\", ben@example.org, judge, Tech\n"
            ."Cy Example, cy@example.org\n"
            ."Dee Example, {$existing}, mentor\n"
            ."No Email, not-an-email, mentor\n"
            ."Eve Example, eve@example.org, wizard\n"
            ."Fay Example\tfay@example.org\tJudge\tlegal\n";
        $before = OutboundMessage::count();

        $this->asOrganiser()->post('/admin/staff/import', ['rows' => $rows])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Added 4.') && str_contains($m, '1 already had a login'))
            ->assertSessionHasErrors('rows');

        $this->assertSame('law', User::where('email', 'ada@example.org')->value('judge_lens'));
        $this->assertSame('tech', User::where('email', 'ben@example.org')->value('judge_lens'));
        $this->assertSame('law', User::where('email', 'fay@example.org')->value('judge_lens'), 'Rows copied from a spreadsheet are tab-separated');
        $this->assertSame('Ben, Example', User::where('email', 'ben@example.org')->value('name'));
        $this->assertSame('mentor', User::where('email', 'cy@example.org')->value('role'));
        $this->assertNull(User::where('email', 'cy@example.org')->value('judge_lens'));
        $this->assertFalse(User::where('email', 'eve@example.org')->exists());
        $this->assertSame($before, OutboundMessage::count(), 'Adding a list emails nobody');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'staff.imported')->count());
    }

    public function test_a_list_cannot_add_a_safeguarding_lead(): void
    {
        $this->asOrganiser()->post('/admin/staff/import', ['rows' => 'Sam Example, sam@example.org, safeguarding_lead'])->assertSessionHasErrors('rows');
        $this->assertFalse(User::where('email', 'sam@example.org')->exists());
    }

    public function test_the_onboarding_email_carries_the_role_guide_and_a_link_the_log_never_keeps(): void
    {
        $judge = User::create(['name' => 'Law Judge', 'email' => 'law.judge@gmail.com', 'role' => 'judge', 'judge_lens' => 'law', 'password' => 'x']);

        $this->asOrganiser()->post("/admin/staff/{$judge->id}/onboard")->assertSessionHas('success');

        $this->assertNotNull($judge->fresh()->onboarded_at);
        $logged = OutboundMessage::where('purpose', 'staff_onboarding')->sole()->body;
        $this->assertStringContainsString('law panel', $logged);
        $this->assertStringContainsString('How should the law keep children safe online', $logged);
        $this->assertStringNotContainsString('/staff/welcome/', $logged);
        $sent = collect(app('mailer')->getSymfonyTransport()->messages())->last()->getOriginalMessage()->getTextBody();
        $this->assertStringContainsString('/staff/welcome/', $sent);
    }

    public function test_onboard_all_emails_only_active_mentors_and_judges_not_yet_onboarded(): void
    {
        User::whereIn('role', ['judge', 'mentor'])->update(['onboarded_at' => null]);
        User::where('role', 'mentor')->first()->forceFill(['onboarded_at' => now()])->save();
        User::where('role', 'judge')->first()->forceFill(['disabled_at' => now()])->save();
        $expected = User::whereIn('role', ['judge', 'mentor'])->whereNull('disabled_at')->whereNull('onboarded_at')->count();

        $this->asOrganiser()->post('/admin/staff/onboard-all')->assertSessionHas('success');

        $this->assertSame($expected, OutboundMessage::where('purpose', 'staff_onboarding')->count());
        $this->assertSame(0, User::where('role', 'organiser')->whereNotNull('onboarded_at')->count());

        $this->asOrganiser()->post('/admin/staff/onboard-all')->assertSessionHas('success', fn ($m) => str_contains($m, 'already'));
        $this->assertSame($expected, OutboundMessage::where('purpose', 'staff_onboarding')->count(), 'Nobody is emailed twice');
    }

    public function test_mentors_cannot_import_or_onboard(): void
    {
        $mentor = User::where('role', 'mentor')->first();
        $mentor->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($mentor)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/admin/staff/import', ['rows' => 'X, x@example.org, judge'])->assertForbidden();
        $this->assertFalse(User::where('email', 'x@example.org')->exists());
    }

    public function test_the_judge_panel_is_set_from_the_staff_form_and_cleared_for_other_roles(): void
    {
        $this->asOrganiser()->post('/admin/staff', ['name' => 'Tech Judge', 'email' => 'tj@example.org', 'role' => 'judge', 'judge_lens' => 'tech'])->assertSessionHas('success');
        $user = User::where('email', 'tj@example.org')->sole();
        $this->assertSame('tech', $user->judge_lens);

        $this->asOrganiser()->put("/admin/staff/{$user->id}", ['name' => 'Tech Judge', 'role' => 'mentor', 'judge_lens' => 'tech']);
        $this->assertNull($user->fresh()->judge_lens);

        $this->asOrganiser()->post('/admin/staff', ['name' => 'Bad', 'email' => 'bad@example.org', 'role' => 'judge', 'judge_lens' => 'magic'])->assertSessionHasErrors('judge_lens');
    }
}
