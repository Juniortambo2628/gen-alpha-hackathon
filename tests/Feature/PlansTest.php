<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organisation;
use App\Models\Registration;
use App\Models\User;
use App\Services\EventBuilder;
use App\Services\EventChecklist;
use App\Services\EventTemplates;
use App\Services\Plans;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Plans and what they allow (ROADMAP-V5 Part C, DECISIONS 131). */
class PlansTest extends TestCase
{
    use RefreshDatabase;

    private Event $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->home = Event::current();
    }

    /** A school on $plan with one draft event, and its organiser. */
    private function school(string $plan = 'starter', array $basics = []): array
    {
        $org = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy', 'plan' => $plan]);
        $event = $this->event($org, $basics);
        $user = User::factory()->create(['email_verified_at' => now(), 'role' => null]);
        $user->giveRole('organiser', $event);

        return [$org, $event, $user];
    }

    private function event(Organisation $org, array $basics = []): Event
    {
        static $n = 0;
        $n++;

        return EventBuilder::create($org, array_merge([
            'name' => "Day $n", 'slug' => "day-$n", 'date' => now()->addMonth()->toDateString(), 'start_time' => '09:00', 'end_time' => '15:00',
            'online' => false, 'venue' => 'Main hall', 'part_of' => '', 'audience' => 'school', 'participants' => 50, 'teams' => 10,
            'contact_email' => 'events@sample.ac.ke', 'contact_phone' => '',
        ], $basics), EventTemplates::settings('school_day'));
    }

    private function as(User $user, Event $event)
    {
        return $this->actingAs($user)->withSession([Event::SESSION_KEY => $event->id, 'auth.password_confirmed_at' => time()]);
    }

    private function limits(string $plan, array $limits): void
    {
        $plans = config('hatua.plans');
        foreach ($plans as &$p) {
            if ($p['id'] === $plan) {
                $p['limits'] = array_merge($p['limits'], $limits);
            }
        }
        config(['hatua.plans' => $plans]);
    }

    public function test_organisations_from_before_plans_and_the_installs_own_are_on_enterprise(): void
    {
        $this->assertSame('enterprise', $this->home->organisation->plan);
        $this->assertNull(Plans::participants($this->home->organisation));
        $this->assertNull(Plans::publishBlock($this->home));
        $this->assertSame('starter', Organisation::create(['name' => 'New', 'slug' => 'new'])->fresh()->plan, 'A new organisation starts free');
        // A fresh install makes its own organisation the first time it is needed: on Enterprise too.
        config(['hatua.organisation.slug' => 'fresh-install', 'hatua.organisation.name' => 'Fresh']);
        $this->assertSame('enterprise', Organisation::default()->fresh()->plan);
    }

    public function test_starter_has_one_live_event_at_a_time(): void
    {
        [$org, $event, $user] = $this->school();
        $this->as($user, $event)->post('/admin/event/publish', ['publish' => true])->assertSessionHas('success');
        $this->assertFalse($event->fresh()->isDraft());

        $second = $this->event($org);
        $this->assertStringStartsWith('The Starter plan has 1 live event at a time', Plans::publishBlock($second));
        $this->assertContains('plan', array_column(EventChecklist::blocking($second), 'key'));
        $this->as($user, $second)->post('/admin/event/publish', ['publish' => true])->assertSessionHas('error');
        $this->assertTrue($second->fresh()->isDraft());

        // Once the first is over, it no longer counts.
        $event->applyOverrides(['date' => now()->subDay()->toDateString()]);
        $this->assertNull(Plans::publishBlock($second->fresh()));
    }

    public function test_school_has_its_events_a_year(): void
    {
        $this->limits('school', ['events_per_year' => 1]);
        [$org, $event] = $this->school('school');
        $event->forceFill(['status' => Event::PUBLISHED])->save();
        $next = $this->event($org);
        $this->assertSame('The School plan has 1 events a year, and '.now()->addMonth()->year.' has them all: choose a bigger plan on Billing.', Plans::publishBlock($next));
        $later = $this->event($org, ['date' => now()->addYears(2)->toDateString()]);
        $this->assertNull(Plans::publishBlock($later), 'Another year has its own');
    }

    public function test_participants_an_event_are_capped_on_the_forms(): void
    {
        [$org, $event, $user] = $this->school();
        $basics = EventBuilder::basics($event);
        $this->as($user, $event)->post('/admin/event/basics', ['participants' => 61] + $basics)
            ->assertSessionHasErrors(['participants' => 'The Starter plan has up to 60 participants an event. Choose a bigger plan on Billing for more.']);
        $this->as($user, $event)->post('/admin/event/basics', ['participants' => 60] + $basics)->assertSessionHasNoErrors();
        $this->as($user, $event)->post('/admin/events', ['from' => 'template:school_day', 'participants' => 200, 'slug' => 'big-day'] + $basics)
            ->assertSessionHasErrors('participants');

        // An event over the cap (from before, or a lapsed plan) cannot be published until it is lowered.
        $event->applyOverrides(['capacity' => ['teens' => 90]]);
        $this->assertStringContainsString('up to 60 participants an event', Plans::publishBlock($event->fresh()));
    }

    public function test_registrations_stop_at_the_plans_participants(): void
    {
        $this->limits('starter', ['participants' => 2]);
        [$org, $event] = $this->school();
        $event->forceFill(['status' => Event::PUBLISHED])->save();
        $event->applyOverrides(['consent' => ['self' => true]]);
        Event::use($event);
        $make = fn (string $code) => Registration::create(['event_id' => $event->id, 'role' => 'teen', 'status' => 'confirmed', 'code' => $code, 'first_name' => 'A', 'age' => 14]);
        $make('T-9001');
        $make('T-9002');
        // Adults on the team side are not participants.
        Registration::create(['event_id' => $event->id, 'role' => 'mentor', 'status' => 'confirmed', 'code' => 'M-9001', 'first_name' => 'M']);
        try {
            $make('T-9003');
            $this->fail('The third participant was let in');
        } catch (ValidationException $e) {
            $this->assertSame('This event is full: it has room for 2 participants. Ask the organisers about a waiting list.', $e->errors()['capacity'][0]);
        }
        // A withdrawn one makes room.
        Registration::where('code', 'T-9001')->update(['status' => 'withdrawn']);
        $make('T-9003');

        // On a public form, the message is the page's.
        Event::forgetCurrent();
        $this->withSession([Event::SESSION_KEY => $event->id])->post('/participant', [
            'full_name' => 'Wanjiru Example', 'age' => 19, 'email' => 'w@example.org', 'phone' => '0712 000 444',
            'media_consent' => 'opt_in', 'participation_ack' => true, 'conduct_ack' => true, 'privacy_ack' => true,
        ])->assertSessionHasErrors('capacity');
        $this->assertSame(2, Registration::withoutGlobalScopes()->where('event_id', $event->id)->where('role', 'teen')->where('status', '!=', 'withdrawn')->count());
    }

    public function test_a_lapsed_paid_plan_is_held_to_starter_after_the_grace_days(): void
    {
        [$org] = $this->school('school');
        $org->forceFill(['plan_paid_until' => now()->subDays(3)])->save();
        $this->assertSame('school', Plans::of($org->fresh())['id'], 'Within the grace days');
        $org->forceFill(['plan_paid_until' => now()->subDays(8)])->save();
        $plan = Plans::of($org->fresh());
        $this->assertSame(['starter', 'school', true], [$plan['id'], $plan['chosen'], $plan['lapsed']]);
        $this->assertSame(60, Plans::participants($org->fresh()));
    }

    public function test_branding_domain_and_kiosks_follow_the_plan(): void
    {
        [$org, $event, $user] = $this->school();
        $this->as($user, $event)->post('/admin/branding', ['name' => 'Sample Academy', 'accent' => '#123456'])
            ->assertSessionHas('error', 'Your own logo, colours and emails come with the School plan. See Billing.');
        $this->as($user, $event)->post('/admin/branding/profile', ['footer_about' => 'Hi'])->assertSessionHas('error');
        $this->as($user, $event)->post('/admin/branding/domain', ['domain' => 'hack.sample.ac.ke'])
            ->assertSessionHas('error', 'Your own web address comes with the Network plan. See Billing.');
        $this->as($user, $event)->post('/admin/kiosks', ['name' => 'Door'])->assertSessionHas('error', 'Walk-in kiosks come with the School plan. See Billing.');
        $this->assertNull($org->fresh()->brand);
        $this->assertNull($org->fresh()->domain);

        $org->forceFill(['plan' => 'school'])->save();
        $this->as($user, $event)->post('/admin/branding', ['name' => 'Sample Academy', 'accent' => '#123456'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->as($user, $event)->post('/admin/kiosks', ['name' => 'Door'])->assertSessionMissing('error');
        $this->as($user, $event)->post('/admin/branding/domain', ['domain' => 'hack.sample.ac.ke'])->assertSessionHas('error');
        $org->forceFill(['plan' => 'network'])->save();
        $this->as($user, $event)->post('/admin/branding/domain', ['domain' => 'hack.sample.ac.ke'])->assertSessionMissing('error');
        $this->assertSame('hack.sample.ac.ke', $org->fresh()->domain);
    }

    public function test_the_billing_page_shows_the_plan_and_what_is_used(): void
    {
        [$org, $event, $user] = $this->school();
        $event->forceFill(['status' => Event::PUBLISHED])->save();
        $this->as($user, $event)->get('/admin/billing')->assertOk()->assertInertia(fn ($p) => $p
            ->component('Admin/Billing')
            ->where('plan.id', 'starter')->where('plan.limits.participants', 60)
            ->where('usage.live', 1)->where('usage.biggest', 50)
            ->has('plans', 4));
        $judge = User::factory()->create(['email_verified_at' => now(), 'role' => null]);
        $judge->giveRole('judge', $event);
        $this->as($judge, $event)->get('/admin/billing')->assertForbidden();
    }

    public function test_the_command_shows_and_sets_a_plan(): void
    {
        [$org] = $this->school();
        $this->artisan('hatua:plan', ['organisation' => 'sample-academy'])->expectsOutput('Sample Academy: Starter')->assertSuccessful();
        $this->artisan('hatua:plan', ['organisation' => 'sample-academy', 'plan' => 'school', '--period' => 'yearly', '--until' => '2027-12-31'])
            ->expectsOutput('Sample Academy: School, paid until 2027-12-31')->assertSuccessful();
        $org->refresh();
        $this->assertSame(['school', 'yearly', '2027-12-31'], [$org->plan, $org->plan_period, $org->plan_paid_until->toDateString()]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'organisation.plan', 'subject' => 'sample-academy']);
        $this->artisan('hatua:plan', ['organisation' => 'sample-academy', 'plan' => 'gold'])->assertFailed();
        $this->artisan('hatua:plan', ['organisation' => 'nobody'])->assertFailed();
    }
}
