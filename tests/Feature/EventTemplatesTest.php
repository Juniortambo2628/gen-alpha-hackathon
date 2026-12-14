<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Team;
use App\Models\User;
use App\Services\Deck;
use App\Services\EventChecklist;
use App\Services\EventTemplates;
use App\Services\Judging;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The event builder, stage 5 (ROADMAP-V5 B3, DECISIONS 130): templates beyond GenAlpha, and the publish checklist. */
class EventTemplatesTest extends TestCase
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

    private function make(string $template, array $over = []): Event
    {
        $this->actingAs($this->organiser())->post('/admin/events', array_merge([
            'from' => "template:$template", 'name' => 'Innovation Day 2027', 'slug' => 'innovation-day-2027',
            'date' => '2027-03-20', 'start_time' => '09:00', 'end_time' => '15:00', 'online' => false,
            'venue' => 'Main hall, Sample Academy', 'part_of' => '', 'audience' => 'school',
            'participants' => 60, 'teams' => 12, 'contact_email' => 'events@sample.ac.ke', 'contact_phone' => '',
        ], $over))->assertSessionHasNoErrors();
        $event = Event::where('slug', $over['slug'] ?? 'innovation-day-2027')->firstOrFail();
        Event::use($event);

        return $event;
    }

    public function test_every_template_is_offered_and_makes_a_working_event(): void
    {
        $this->actingAs($this->organiser())->get('/admin/events/new')->assertInertia(fn ($p) => $p
            ->has('templates', 4)->where('templates.university_24h.audience', 'university')->where('templates.online_global.online', true));

        foreach (array_keys(config('templates')) as $i => $key) {
            $event = $this->make($key, ['slug' => "event-$i"]);
            $tpl = config("templates.$key.settings");
            $this->assertSame(array_column($tpl['tracks'], 'key'), array_column($event->tracks(), 'key'), $key);
            $this->assertSame(array_column($tpl['criteria'], 'key'), array_keys($event->setting('criteria')), "$key: criteria are read keyed");
            $this->assertSame(array_column($tpl['run_of_show'], 'key'), array_column($event->phases(), 'key'));
            $this->assertSame($tpl['consent']['self'], (bool) $event->setting('consent.self'));
            $this->assertSame('Innovation Day 2027', $event->setting('name'), 'The basics win over the template');

            // GenAlpha's own content is left out: the Bill's clauses, its personas, its practice deck, its ticket.
            $this->assertNotContains('rate', array_column($event->unlockables(), 'key'), $key);
            $this->assertSame([], Deck::personas($event));
            $this->assertFalse(Judging::calibrationOn($event));
            $this->assertSame($tpl['lightning_prompts'], $event->lightningPrompts());
            $this->assertSame('', $event->setting('ticket_note'));

            // Every step a phase can open is opened by one, and nothing needed is missing to publish.
            $checks = collect(EventChecklist::for($event))->keyBy('key');
            $this->assertTrue($checks['unlocks']['ok'], "$key: {$checks['unlocks']['text']}");
            $this->assertTrue($checks['questions']['ok'], $key);
            $this->assertSame([], EventChecklist::blocking($event), $key);
            foreach ($event->phases() as $p) {
                $this->assertLessThanOrEqual(180, $p['minutes'], "$key: Event settings allows 180 minutes a phase");
            }

            // A team's deck is the template's: title, steps, no rating warm-up.
            $team = Team::create(['event_id' => $event->id, 'number' => 1, 'stream' => $event->tracks()[0]['key']]);
            $deck = Deck::full($team);
            $this->assertSame(array_column($tpl['deliverables']['decks']['shape'], 'key'), array_column($deck['template']['steps'], 'key'));
            $this->assertNull($deck['team']['persona']);
            $this->assertFalse($team->rates());
            Event::forgetCurrent();
        }
    }

    public function test_genalpha_keeps_its_own_content(): void
    {
        $this->assertContains('rate', array_column($this->home->unlockables(), 'key'));
        $this->assertTrue(Judging::calibrationOn($this->home));
        $this->assertSame(config('decks.personas'), Deck::personas($this->home));
        $this->assertSame(config('workspace.lightning_prompts'), $this->home->lightningPrompts());
        $judge = User::withRole('judge')->firstOrFail();
        $judge->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($judge)->get('/judge')->assertInertia(fn ($p) => $p->whereNot('calibration', null));
    }

    public function test_judges_of_a_template_event_have_no_practice_deck(): void
    {
        $event = $this->make('school_day');
        $judge = User::withRole('judge', $this->home)->firstOrFail();
        $judge->forceFill(['email_verified_at' => now()])->save();
        $judge->giveRole('judge', $event);
        $this->actingAs($judge)->withSession([Event::SESSION_KEY => $event->id])->get('/judge')->assertInertia(fn ($p) => $p->where('calibration', null));
        $this->actingAs($judge)->withSession([Event::SESSION_KEY => $event->id])->post('/judge/calibration', ['criteria' => []])->assertNotFound();
    }

    public function test_deliverables_compare_with_the_templates_own_steps(): void
    {
        $event = $this->make('university_24h');
        $this->assertFalse($event->prototypeOn());
        $page = fn () => $this->actingAs($this->organiser())->withSession([Event::SESSION_KEY => $event->id])->get('/admin/event/deliverables')->viewData('page')['props'];
        $deck = $page()['decks'][0];
        $this->assertFalse($deck['changed']);
        $this->assertSame(array_column($deck['steps'], 'key'), array_column($deck['standard'], 'key'), 'Back to the template, not to GenAlpha');

        $post = fn (bool $builder) => $this->actingAs($this->organiser())->withSession([Event::SESSION_KEY => $event->id])
            ->post('/admin/event/deliverables', ['builder' => $builder, 'decks' => ['shape' => ['steps' => $deck['steps']]]]);
        $post(false)->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->overrides, 'Saving the template as it is stores nothing');

        // The template has the prototype off; switching it on sticks.
        $post(true)->assertSessionHasNoErrors();
        $this->assertSame(['deliverables' => ['prototype' => true]], $event->fresh()->overrides);
        $this->assertTrue($event->fresh()->prototypeOn());
        $post(false)->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->overrides);
    }

    public function test_publishing_waits_for_what_is_needed(): void
    {
        $event = $this->make('university_24h', ['audience' => 'university']);
        $publish = fn () => $this->actingAs($this->organiser())->withSession([Event::SESSION_KEY => $event->id])->post('/admin/event/publish', ['publish' => true]);

        // An event for adults where adults cannot consent for themselves: nobody could register.
        $event->applyOverrides(['consent' => ['self' => false], 'contact_email' => '']);
        Event::forgetCurrent();
        $this->assertSame(['contact', 'consent'], array_column(EventChecklist::blocking($event->fresh()), 'key'));
        $publish()->assertSessionHas('error', fn ($m) => str_starts_with($m, 'Not published yet. First: A contact email'));
        $this->assertTrue($event->fresh()->isDraft());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'event.published', 'subject' => $event->slug]);

        $this->actingAs($this->organiser())->withSession([Event::SESSION_KEY => $event->id])->get('/admin/event/basics')
            ->assertInertia(fn ($p) => $p->where('checklist', fn ($items) => collect($items)->firstWhere('key', 'contact')['ok'] === false));

        $event->applyOverrides([]);
        Event::forgetCurrent();
        $publish()->assertSessionHas('success');
        $this->assertFalse($event->fresh()->isDraft());
        // Back to draft is never held back.
        $this->actingAs($this->organiser())->withSession([Event::SESSION_KEY => $event->id])->post('/admin/event/publish', ['publish' => false])->assertSessionHas('success');
        $this->assertTrue($event->fresh()->isDraft());
    }

    public function test_the_checks_say_what_to_look_at(): void
    {
        $event = $this->make('school_day');
        $event->applyOverrides([
            'shortlist' => 20,
            'team_size' => ['min' => 1, 'max' => 2],
            'tracks' => [['key' => 'school', 'label' => 'Fix it at school', 'question' => '', 'deck' => 'shape']],
            'run_of_show' => [['key' => 'welcome', 'title' => 'Welcome', 'minutes' => 10, 'unlocks' => ['team', 'problem'], 'bonus' => false]],
        ]);
        Event::forgetCurrent();
        $checks = collect(EventChecklist::for($event->fresh()))->keyBy('key');
        $this->assertFalse($checks['shortlist']['ok']);
        $this->assertSame('20 teams pitch, but there are at most 12 teams.', $checks['shortlist']['text']);
        $this->assertSame('60 participants do not fit in 12 teams of up to 2: allow bigger teams, or more of them.', $checks['team_size']['text']);
        $this->assertSame('Fix it at school has no question for teams to answer.', $checks['questions']['text']);
        $this->assertSame('No phase opens “Our idea”, “Our prototype”, “What changes” and “What we need”: teams cannot start them.', $checks['unlocks']['text']);
        $this->assertFalse($checks['judges']['ok']);
        $this->assertSame([], EventChecklist::blocking($event->fresh()), 'Checks never stop publishing');
    }
}
