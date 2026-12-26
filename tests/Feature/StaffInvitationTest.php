<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organisation;
use App\Models\OutboundMessage;
use App\Models\StaffInvitation;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Somebody with a login elsewhere is asked before joining, and a new organisation appoints its Safeguarding Lead (DECISIONS 134). */
class StaffInvitationTest extends TestCase
{
    use RefreshDatabase;

    private Event $home;

    private Event $school;

    private User $head; // the school's organiser

    private User $guest; // a judge at the home event

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->home = Event::current();
        $org = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy']);
        $this->school = Event::create(['organisation_id' => $org->id, 'slug' => 'innovation-day', 'name' => 'Innovation Day',
            'settings' => array_merge($this->home->settings, ['slug' => 'innovation-day', 'name' => 'Innovation Day'])]);
        $this->head = $this->login('head@sample.ac.ke', 'organiser', $this->school);
        $this->guest = $this->login('guest@partner.ac.ke', 'judge', $this->home, 'Hidden Realname');
    }

    private function login(string $email, ?string $role, Event $event, string $name = 'Example Person'): User
    {
        $user = User::factory()->create(['name' => $name, 'email' => $email, 'email_verified_at' => now(), 'role' => null]);
        $role && $user->giveRole($role, $event);

        return $user;
    }

    private function as(User $user, Event $event)
    {
        Event::forgetCurrent();

        return $this->actingAs($user)->withSession([Event::SESSION_KEY => $event->id, 'auth.password_confirmed_at' => time(), 'auth.strong' => true]);
    }

    private function invite(string $email, string $role)
    {
        return $this->as($this->head, $this->school)->post('/admin/staff', ['name' => 'X', 'email' => $email, 'role' => $role]);
    }

    private function link(string $email): string
    {
        $mail = collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage())
            ->filter(fn ($m) => $m->getTo()[0]->getAddress() === $email)->last();
        preg_match('#https?://[^/\s]+(/staff/invitation/\S+)#', $mail->getTextBody(), $m);

        return $m[1];
    }

    public function test_the_role_waits_for_them_to_accept_and_their_name_stays_private_until_then(): void
    {
        $this->invite('guest@partner.ac.ke', 'mentor')->assertSessionHas('success', fn ($m) => ! str_contains($m, 'Hidden'));
        $this->assertNull($this->guest->fresh()->roleIn($this->school));
        $this->as($this->head, $this->school)->get('/admin/staff')->assertDontSee('Hidden Realname')
            ->assertInertia(fn ($p) => $p->where('invitations.0.email', 'guest@partner.ac.ke')->where('invitations.0.role', 'Mentor'));
        $link = $this->link('guest@partner.ac.ke');
        $this->assertStringNotContainsString(basename($link), (string) OutboundMessage::anyEvent()->pluck('body')->implode(' '), 'The log keeps no working link');

        // Only for the login it was sent to.
        $other = $this->login('other@example.org', 'judge', $this->home);
        $this->as($other, $this->home)->get($link)->assertOk()->assertInertia(fn ($p) => $p->where('invitation', null))->assertDontSee('Sample Academy');
        $this->as($other, $this->home)->post($link, ['accept' => true])->assertNotFound();

        $this->as($this->guest, $this->home)->get($link)->assertInertia(fn ($p) => $p->where('invitation.organisation', 'Sample Academy')->where('invitation.role', 'Mentor'));
        $this->as($this->guest, $this->home)->post($link, ['accept' => true])->assertRedirect('/e/innovation-day/my-day');
        $this->assertSame(['mentor', 'judge'], [$this->guest->fresh()->roleIn($this->school), $this->guest->fresh()->roleIn($this->home)]);
        $this->as($this->guest, $this->home)->post($link, ['accept' => true])->assertNotFound();
        $this->as($this->head, $this->school)->get('/admin/staff')->assertSee('Hidden Realname');
    }

    public function test_an_invitation_can_be_declined_cancelled_or_run_out(): void
    {
        $this->invite('guest@partner.ac.ke', 'mentor');
        $link = $this->link('guest@partner.ac.ke');
        $this->as($this->guest, $this->home)->post($link, ['accept' => false])->assertRedirect('/my-day');
        $this->assertSame([0, null], [StaffInvitation::count(), $this->guest->fresh()->roleIn($this->school)]);

        $this->invite('guest@partner.ac.ke', 'mentor');
        $id = StaffInvitation::sole()->id;
        $elsewhere = $this->login('lead@example.org', 'organiser', $this->home);
        $this->as($elsewhere, $this->home)->post("/admin/staff/invitations/{$id}/cancel")->assertNotFound();
        $this->as($this->head, $this->school)->post("/admin/staff/invitations/{$id}/cancel")->assertSessionHas('success');
        $this->as($this->guest, $this->home)->post($this->link('guest@partner.ac.ke'), ['accept' => true])->assertNotFound();

        // Asked again: the older link stops, and the new one runs out.
        $this->invite('guest@partner.ac.ke', 'mentor');
        $first = $this->link('guest@partner.ac.ke');
        $this->invite('guest@partner.ac.ke', 'judge');
        $this->assertSame(1, StaffInvitation::count());
        $this->as($this->guest, $this->home)->post($first, ['accept' => true])->assertNotFound();
        $this->travel(8)->days();
        $this->as($this->guest, $this->home)->post($this->link('guest@partner.ac.ke'), ['accept' => true])->assertNotFound();
        $this->artisan('model:prune', ['--model' => [StaffInvitation::class]]);
        $this->assertSame(0, StaffInvitation::count());
    }

    public function test_staff_of_the_same_organisation_join_its_other_events_at_once(): void
    {
        $next = Event::create(['organisation_id' => $this->school->organisation_id, 'slug' => 'day-two', 'name' => 'Day Two', 'settings' => $this->school->settings]);
        $ours = $this->login('ours@sample.ac.ke', 'judge', $this->school);
        $this->as($this->head, $next)->post('/admin/staff', ['name' => 'X', 'email' => 'ours@sample.ac.ke', 'role' => 'judge'])->assertSessionHas('success');
        $this->assertSame(['judge', 0], [$ours->fresh()->roleIn($next), StaffInvitation::count()]);
    }

    public function test_a_new_organisation_appoints_its_first_safeguarding_lead_and_then_only_they_do(): void
    {
        $this->as($this->head, $this->school)->get('/admin/staff')->assertInertia(fn ($p) => $p->where('needsLead', true)
            ->where('roles', fn ($r) => collect($r)->pluck('value')->contains('safeguarding_lead')));
        $this->invite('deputy@sample.ac.ke', 'safeguarding_lead')->assertSessionHas('success');
        $lead = User::where('email', 'deputy@sample.ac.ke')->sole();
        $this->assertSame('safeguarding_lead', $lead->roleIn($this->school));

        // Asked before the first one signs up; too late once they have.
        $this->invite('guest@partner.ac.ke', 'safeguarding_lead')->assertSessionHas('success');
        $lead->forceFill(['email_verified_at' => now()])->save();
        $this->as($this->guest, $this->home)->post($this->link('guest@partner.ac.ke'), ['accept' => true])->assertForbidden();
        $this->assertNull($this->guest->fresh()->roleIn($this->school));

        $this->invite('second@sample.ac.ke', 'safeguarding_lead')->assertForbidden();
        $this->as($this->head, $this->school)->post("/admin/staff/{$lead->id}/remove")->assertForbidden();
        $this->as($this->head, $this->school)->get('/admin/staff')->assertInertia(fn ($p) => $p->where('needsLead', false));
        $this->as($this->head, $this->school)->get('/admin/safeguarding')->assertForbidden();
        $this->as($lead, $this->school)->get('/admin/safeguarding')->assertOk();
        // The lead may offer it, and that holds.
        $this->as($lead, $this->school)->post('/admin/staff', ['name' => 'X', 'email' => 'guest@partner.ac.ke', 'role' => 'safeguarding_lead'])->assertSessionHas('success');
        $this->as($this->guest, $this->home)->post($this->link('guest@partner.ac.ke'), ['accept' => true])->assertRedirect();
        $this->assertSame('safeguarding_lead', $this->guest->fresh()->roleIn($this->school));
    }
}
