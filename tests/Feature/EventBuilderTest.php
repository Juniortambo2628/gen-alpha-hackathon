<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organisation;
use App\Models\Registration;
use App\Models\SiteContent;
use App\Models\User;
use App\Support\ContentSync;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The event builder, stage 1 (ROADMAP-V5 B3, DECISIONS 125): new events, their basics, drafts and publishing. */
class EventBuilderTest extends TestCase
{
    use RefreshDatabase;

    private Event $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->home = Event::current();
    }

    private function organiser(): User
    {
        $user = User::withRole('organiser')->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function basics(array $over = []): array
    {
        return array_merge([
            'from' => 'template:genalpha', 'name' => 'Innovation Day 2027', 'slug' => 'innovation-day-2027',
            'date' => '2027-03-20', 'start_time' => '10:00', 'end_time' => '15:00', 'online' => false,
            'venue' => 'Main hall, Sample Academy, Nakuru', 'part_of' => '', 'audience' => 'school',
            'participants' => 120, 'teams' => 15, 'contact_email' => 'Events@Sample.ac.ke', 'contact_phone' => '+254 700 000 000',
        ], $over);
    }

    private function make(array $over = []): Event
    {
        $this->actingAs($this->organiser())->post('/admin/events', $this->basics($over))->assertSessionHasNoErrors()->assertRedirect('/admin/event/basics');

        return Event::where('slug', $over['slug'] ?? 'innovation-day-2027')->firstOrFail();
    }

    public function test_an_organiser_makes_an_event_from_the_genalpha_template_as_a_draft(): void
    {
        $event = $this->make();
        $this->assertTrue($event->isDraft());
        $this->assertSame($this->home->organisation_id, $event->organisation_id);
        $this->assertSame($event->id, session(Event::SESSION_KEY), 'The new event is the one open now');
        $this->assertSame('Innovation Day 2027', $event->setting('name'));
        $this->assertSame('Saturday 20 March 2027', $event->setting('date_label'));
        // Dates keep their spacing from the template: GenAlpha's data went 58 days after the day, so does this one's.
        $this->assertSame('2027-05-17', $event->setting('data_deletion_date'));
        $this->assertSame('2027-03-16', $event->setting('day0_briefing_date'));
        $this->assertSame('16 March, online', $event->setting('day0_briefing_label'));
        // Check-in keeps its 15 minutes before the start.
        $this->assertSame('09:45', $event->setting('check_in_time'));
        $this->assertSame(120, $event->setting('capacity.teens'));
        $this->assertSame(15, $event->setting('capacity.teams'));
        $this->assertSame('events@sample.ac.ke', $event->setting('contact_email'));
        $this->assertSame('Innovation Day 2027', $event->setting('festival'), 'On its own, the name stands in for the festival');
        // The rest comes from the template: the judging criteria, the run of show.
        $this->assertSame(array_keys(config('event.criteria')), array_keys($event->setting('criteria')));
        $this->assertCount(count(config('event.run_of_show')), $event->phases());
        $this->assertDatabaseHas('audit_logs', ['action' => 'event.created', 'subject' => 'innovation-day-2027']);
        // The public copy shows its own facts: name, day, times and hall, in each language.
        Event::use($event);
        $this->assertSame('Innovation Day 2027 · Saturday 20 March 2027', SiteContent::get('home')['eyebrow']);
        $this->assertStringStartsWith('Innovation Day 2027 is a three-hour challenge', SiteContent::get('home')['intro']);
        $this->assertSame('10:00 to 15:00, Main hall', SiteContent::get('home')['stats'][1]['small'] ?? null);
        app()->setLocale('fr');
        $this->assertSame('Samedi 20 mars', SiteContent::get('register')['closed_eyebrow']);
        app()->setLocale('en');
        Event::forgetCurrent();
        // Nothing of the GenAlpha event changed.
        $this->assertSame(config('event.name'), $this->home->fresh()->setting('name'));
    }

    public function test_a_copy_takes_the_settings_but_not_the_people(): void
    {
        $this->home->applyOverrides(['criteria' => ['impact' => ['weight' => 3]], 'shortlist' => 4]);
        $this->assertGreaterThan(0, Registration::where('event_id', $this->home->id)->count());
        $event = $this->make(['from' => 'event:'.$this->home->id, 'online' => true, 'venue' => '']);
        $this->assertSame(3, $event->setting('criteria.impact.weight'));
        $this->assertSame(4, $event->setting('shortlist'));
        $this->assertSame('Online', $event->setting('venue'));
        $this->assertTrue($event->setting('online'));
        Event::forgetCurrent();
        $this->assertSame(0, Registration::withoutGlobalScopes()->where('event_id', $event->id)->count());
    }

    public function test_settings_changes_on_a_new_event_keep_its_basics(): void
    {
        $event = $this->make();
        $event->applyOverrides(['ticket_note' => 'Free entry']);
        $event->refresh();
        $this->assertSame('Free entry', $event->setting('ticket_note'));
        $this->assertSame('Innovation Day 2027', $event->setting('name'));
        $this->assertSame('2027-03-20', $event->setting('date'));
        // A deploy's content sync still touches only the GenAlpha event.
        ContentSync::run();
        $this->assertSame('Innovation Day 2027', $event->fresh()->setting('name'));
        $this->assertSame('Free entry', $event->fresh()->setting('ticket_note'));
    }

    public function test_a_draft_opens_only_for_its_organisations_staff_until_published(): void
    {
        $event = $this->make();
        $user = $this->organiser();
        // Staff open it, and see it marked as a draft.
        $this->actingAs($user)->get('/e/innovation-day-2027')->assertRedirect('/');
        $this->get('/')->assertOk()->assertInertia(fn ($p) => $p->where('eventSlug', 'innovation-day-2027')->where('eventDraft', true));

        // Guests: the link is not found, and a browser that had it open falls back to the published event.
        auth()->logout();
        $this->get('/e/innovation-day-2027')->assertNotFound();
        $this->withSession([Event::SESSION_KEY => $event->id])->get('/')->assertInertia(fn ($p) => $p->where('eventSlug', $this->home->slug)->where('eventDraft', false));
        // Staff of another organisation: not found either.
        $other = Organisation::create(['name' => 'Other School', 'slug' => 'other-school']);
        $outsider = User::factory()->create(['email_verified_at' => now(), 'role' => null]);
        $outsider->giveRole('organiser', Event::create(['organisation_id' => $other->id, 'slug' => 'other-day', 'name' => 'Other Day', 'settings' => $this->home->settings]));
        $this->actingAs($outsider)->get('/e/innovation-day-2027')->assertNotFound();

        $this->actingAs($user)->withSession([Event::SESSION_KEY => $event->id])->post('/admin/event/publish', ['publish' => true])->assertSessionHasNoErrors();
        $this->assertFalse($event->fresh()->isDraft());
        auth()->logout();
        $this->get('/e/innovation-day-2027')->assertRedirect('/');
        $this->assertDatabaseHas('audit_logs', ['action' => 'event.published']);
    }

    public function test_basics_are_edited_and_a_published_events_link_stays(): void
    {
        $event = $this->make();
        $user = $this->organiser();
        $this->actingAs($user)->withSession([Event::SESSION_KEY => $event->id])->get('/admin/event/basics')->assertOk()
            ->assertInertia(fn ($p) => $p->where('basics.name', 'Innovation Day 2027')->where('basics.venue', 'Main hall, Sample Academy, Nakuru')->where('draft', true));
        $this->actingAs($user)->withSession([Event::SESSION_KEY => $event->id])
            ->post('/admin/event/basics', $this->basics(['name' => 'Innovation Day', 'slug' => 'innovation-day', 'date' => '2027-03-27']))->assertSessionHasNoErrors();
        $event->refresh();
        $this->assertSame(['Innovation Day', 'innovation-day', '2027-03-27', '2027-05-24'], [$event->name, $event->slug, $event->setting('date'), $event->setting('data_deletion_date')]);

        $event->forceFill(['status' => Event::PUBLISHED])->save();
        $this->actingAs($user)->withSession([Event::SESSION_KEY => $event->id])
            ->post('/admin/event/basics', $this->basics(['name' => 'Innovation Day', 'slug' => 'renamed']))->assertSessionHasNoErrors();
        $this->assertSame('innovation-day', $event->fresh()->slug);
    }

    public function test_the_form_is_checked(): void
    {
        $user = $this->organiser();
        $foreign = Event::create(['organisation_id' => Organisation::create(['name' => 'X', 'slug' => 'x'])->id, 'slug' => 'x-day', 'name' => 'X', 'settings' => $this->home->settings]);
        $bad = [
            'slug' => [['slug' => 'Bad Slug'], ['slug' => $this->home->slug]],
            'end_time' => [['end_time' => '09:00']],
            'venue' => [['venue' => '']],
            'from' => [['from' => 'event:'.$foreign->id], ['from' => 'template:nothing']],
            'audience' => [['audience' => 'everyone']],
        ];
        foreach ($bad as $field => $cases) {
            foreach ($cases as $case) {
                $this->actingAs($user)->post('/admin/events', $this->basics($case))->assertSessionHasErrors($field);
            }
        }
        $this->assertSame(0, Event::where('slug', 'innovation-day-2027')->count());
    }

    public function test_the_events_page_lists_the_organisations_events_only(): void
    {
        $this->make();
        Event::create(['organisation_id' => Organisation::create(['name' => 'X', 'slug' => 'x'])->id, 'slug' => 'x-day', 'name' => 'X Day', 'settings' => $this->home->settings]);
        $this->actingAs($this->organiser())->get('/admin/events')->assertOk()
            ->assertInertia(fn ($p) => $p->has('events', 2)->where('events.0.slug', 'innovation-day-2027')->where('events.0.draft', true)->where('events.1.draft', false));
    }

    public function test_judges_and_mentors_cannot_make_events(): void
    {
        foreach (['judge', 'mentor'] as $role) {
            $user = User::withRole($role)->firstOrFail();
            $user->forceFill(['email_verified_at' => now()])->save();
            $this->actingAs($user)->get('/admin/events')->assertForbidden();
            $this->actingAs($user)->post('/admin/events', $this->basics())->assertForbidden();
        }
    }

    public function test_an_organisation_with_only_drafts_shows_nothing_on_its_own_address_but_its_staff_sign_in(): void
    {
        config(['hatua.base_domain' => 'hatua.test']);
        $org = Organisation::create(['name' => 'New School', 'slug' => 'new-school']);
        $draft = Event::create(['organisation_id' => $org->id, 'slug' => 'first-day', 'name' => 'First Day', 'settings' => $this->home->settings, 'status' => Event::DRAFT]);
        $this->get('https://new-school.hatua.test/')->assertNotFound();
        $this->get('https://new-school.hatua.test/login')->assertOk();
        $staff = User::factory()->create(['email_verified_at' => now(), 'role' => null]);
        $staff->giveRole('organiser', $draft);
        $this->actingAs($staff)->get('https://new-school.hatua.test/')->assertOk();
        $draft->forceFill(['status' => Event::PUBLISHED])->save();
        auth()->logout();
        $this->get('https://new-school.hatua.test/')->assertOk();
    }
}
