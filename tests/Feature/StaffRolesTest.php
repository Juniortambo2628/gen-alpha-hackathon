<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organisation;
use App\Models\StaffInvitation;
use App\Models\StaffRole;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Tenancy, stage 4 (ROADMAP-V5 B1, DECISIONS 120): a role belongs to an organisation or one of its events, not to the
 * login. An organiser of one organisation is nobody in another; a judge of one event is nobody in the next.
 */
class StaffRolesTest extends TestCase
{
    use RefreshDatabase;

    private Event $home;

    private Event $sibling; // the same organisation's next event

    private Event $foreign; // another organisation's event

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->home = Event::current();
        $settings = fn ($slug) => array_merge($this->home->settings, ['slug' => $slug, 'name' => ucfirst($slug)]);
        $this->sibling = Event::create(['organisation_id' => $this->home->organisation_id, 'slug' => 'second-day', 'name' => 'Second Day', 'settings' => $settings('second-day')]);
        $school = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy']);
        $this->foreign = Event::create(['organisation_id' => $school->id, 'slug' => 'innovation-day', 'name' => 'Innovation Day', 'settings' => $settings('innovation-day')]);
    }

    private function user(string $role, ?Event $in = null): User
    {
        $user = User::withRole($role, $in ?? $this->home)->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    /** Signed in as this login, with this event open in the browser. */
    private function in(Event $event, User $user)
    {
        return $this->actingAs($user)->withSession([Event::SESSION_KEY => $event->id, 'auth.password_confirmed_at' => time()]);
    }

    public function test_the_role_moved_off_the_login(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'role'));
        $this->assertSame(['organiser', 'safeguarding_lead'], StaffRole::query()->whereNull('event_id')->orderBy('role')->pluck('role')->unique()->values()->all());
        $this->assertSame(0, StaffRole::query()->whereNull('event_id')->whereIn('role', ['judge', 'mentor'])->count(), 'Judges and mentors are per event');
    }

    public function test_an_organiser_runs_every_event_of_their_organisation_and_none_of_anothers(): void
    {
        $organiser = $this->user('organiser');
        $this->assertSame('organiser', $organiser->roleIn($this->home));
        $this->assertSame('organiser', $organiser->roleIn($this->sibling));
        $this->assertNull($organiser->roleIn($this->foreign));

        $this->in($this->sibling, $organiser)->get('/admin/kiosks')->assertOk();
        $this->in($this->foreign, $organiser)->get('/admin/kiosks')->assertForbidden();
        $this->in($this->foreign, $organiser)->get('/admin/staff')->assertForbidden();
    }

    public function test_a_judge_or_mentor_is_staff_of_one_event_only(): void
    {
        $judge = $this->user('judge');
        $mentor = $this->user('mentor');
        $this->assertNull($judge->roleIn($this->sibling));

        $this->in($this->home, $judge)->get('/judge')->assertOk();
        $this->in($this->sibling, $judge)->get('/judge')->assertForbidden();
        $this->in($this->home, $mentor)->get('/mentor')->assertOk();
        $this->in($this->sibling, $mentor)->get('/mentor')->assertForbidden();

        // My day says so, and shows nothing of that event.
        $this->in($this->sibling, $judge)->get('/my-day')->assertOk()
            ->assertInertia(fn ($p) => $p->component('MyDay')->where('nobody', 'Second-day')->missing('tasks')->missing('info'));
        $this->assertTrue($judge->needsTwoFactor() || ! config('genalpha.require_two_factor'), 'A role anywhere keeps the second step');
    }

    public function test_the_staff_page_lists_and_manages_only_this_events_staff(): void
    {
        $organiser = $this->user('organiser');
        $judge = $this->user('judge');

        $this->in($this->home, $organiser)->get('/admin/staff')
            ->assertInertia(fn ($p) => $p->where('rows', fn ($rows) => collect($rows)->pluck('id')->contains($judge->id)));
        $this->in($this->sibling, $organiser)->get('/admin/staff')
            ->assertInertia(fn ($p) => $p->where('rows', fn ($rows) => ! collect($rows)->pluck('id')->contains($judge->id)
                && collect($rows)->pluck('id')->contains($organiser->id)));

        // From the next event the judge is nobody: not found, whatever the action.
        foreach (['remove', 'disable', 'enable', 'link', 'onboard', 'reset-two-factor'] as $action) {
            $this->in($this->sibling, $organiser)->post("/admin/staff/{$judge->id}/{$action}")->assertNotFound();
        }
        $this->in($this->sibling, $organiser)->put("/admin/staff/{$judge->id}", ['name' => 'Renamed', 'role' => 'mentor'])->assertNotFound();
        $this->assertSame('judge', $judge->fresh()->roleIn($this->home));
        $this->assertNull($judge->fresh()->disabled_at);
    }

    public function test_a_login_from_another_organisation_gets_a_role_here_and_keeps_its_own(): void
    {
        $theirs = User::factory()->create(['name' => 'Shared Mentor', 'email' => 'shared@example.org', 'role' => null]);
        $theirs->giveRole('mentor', $this->foreign);
        $password = $theirs->password;
        $organiser = $this->user('organiser');

        $this->in($this->home, $organiser)->post('/admin/staff', ['name' => 'Someone Else', 'email' => 'Shared@Example.org', 'role' => 'judge'])
            ->assertSessionHas('success', fn ($m) => ! str_contains($m, 'Shared Mentor'));
        $this->assertNull($theirs->refresh()->roleIn($this->home), 'Not before they accept (DECISIONS 134)');
        $theirs->giveRole('judge', $this->home); // as accepting does: StaffInvitationTest
        $this->assertSame('judge', $theirs->roleIn($this->home));
        $this->assertSame('mentor', $theirs->roleIn($this->foreign), 'Their role there is untouched');
        $this->assertSame('Shared Mentor', $theirs->name);
        $this->assertSame($password, $theirs->password, 'Nobody resets a shared login\'s password');

        // Adding them again here is refused.
        $this->in($this->home, $organiser)->post('/admin/staff', ['name' => 'Again', 'email' => 'shared@example.org', 'role' => 'mentor'])
            ->assertSessionHasErrors('email');

        // The whole login is not ours to switch off or reset; the role here is ours to take away.
        $this->in($this->home, $organiser)->post("/admin/staff/{$theirs->id}/disable")->assertForbidden();
        $this->in($this->home, $organiser)->post("/admin/staff/{$theirs->id}/reset-two-factor")->assertForbidden();
        $this->in($this->home, $organiser)->put("/admin/staff/{$theirs->id}", ['name' => 'Renamed', 'role' => 'mentor'])->assertSessionHas('success');
        $this->assertSame('Shared Mentor', $theirs->fresh()->name, 'The name belongs to the login');
        $this->assertSame('mentor', $theirs->fresh()->roleIn($this->home));

        $this->in($this->home, $organiser)->get('/admin/staff')
            ->assertInertia(fn ($p) => $p->where('rows', fn ($rows) => collect($rows)->firstWhere('id', $theirs->id)['shared'] === true));
        $this->in($this->home, $organiser)->post("/admin/staff/{$theirs->id}/remove")->assertSessionHas('success');
        $this->assertNull($theirs->fresh()->roleIn($this->home));
        $this->assertSame('mentor', $theirs->fresh()->roleIn($this->foreign));
        $this->assertNull($theirs->fresh()->disabled_at);
    }

    public function test_a_list_gives_a_role_here_to_a_login_from_elsewhere(): void
    {
        $theirs = User::factory()->create(['email' => 'listed@example.org', 'role' => null]);
        $theirs->giveRole('judge', $this->foreign);
        $organiser = $this->user('organiser');

        $this->in($this->home, $organiser)->post('/admin/staff/import', ['rows' => "Listed Person, listed@example.org, mentor\nNew Person, new@example.org, judge"])
            ->assertSessionHas('success', fn ($m) => str_starts_with($m, 'Added 1. Invited 1'));
        $this->assertNull($theirs->fresh()->roleIn($this->home));
        $this->assertSame('mentor', StaffInvitation::sole()->role);
        $this->assertSame('judge', $theirs->fresh()->roleIn($this->foreign));
    }

    public function test_an_organisation_role_and_an_event_role_never_both_count(): void
    {
        $user = User::factory()->create(['role' => null]);
        $user->giveRole('judge', $this->home);
        $user->giveRole('judge', $this->sibling);
        $user->giveRole('organiser', $this->home);
        $this->assertSame(1, $user->staffRoles()->count(), 'An organiser of the organisation needs no per-event rows');
        $this->assertSame('organiser', $user->roleIn($this->sibling));

        $user->giveRole('mentor', $this->sibling);
        $this->assertNull($user->roleIn($this->home), 'Made a mentor of one event, they are no longer the organisation\'s organiser');
        $this->assertSame('mentor', $user->roleIn($this->sibling));
        $this->assertTrue(User::withRole('mentor', $this->sibling)->whereKey($user->id)->exists());
        $this->assertFalse(User::withRole('organiser', $this->home)->whereKey($user->id)->exists());
    }
}
