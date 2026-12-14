<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Score;
use App\Models\SiteContent;
use App\Models\User;
use App\Support\ContentSync;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function payload(array $changes = []): array
    {
        $base = [
            'ticket_note' => config('event.ticket_note'),
            'grand_finale_time' => '18:00', 'toto_tank_time' => '16:45',
            'capacity_teens' => 80, 'capacity_adults' => 40, 'capacity_teams' => 10,
            'phases' => config('event.run_of_show'),
        ];
        foreach (array_keys(config('event.criteria')) as $k) {
            $base["weight_$k"] = 1;
        }

        return array_merge($base, $changes);
    }

    private function organiser(): User
    {
        return User::withRole('organiser')->first();
    }

    public function test_only_organisers_can_change_settings(): void
    {
        $this->actingAs(User::withRole('judge')->first())->get('/admin/settings')->assertForbidden();
        $this->actingAs(User::withRole('judge')->first())->put('/admin/settings', $this->payload())->assertForbidden();
        $this->actingAs($this->organiser())->get('/admin/settings')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/Settings')->where('fields.grand_finale_time.value', '18:00'));
    }

    public function test_changes_go_live_and_survive_the_deploy_sync(): void
    {
        $this->actingAs($this->organiser())->put('/admin/settings', $this->payload([
            'grand_finale_time' => '17:30', 'capacity_teens' => 100, 'ticket_note' => 'Hackathon teens need no ticket.',
        ]))->assertSessionHasNoErrors();

        ContentSync::run();
        $event = Event::current();
        $this->assertSame('17:30', $event->setting('grand_finale_time'));
        $this->assertSame(100, $event->setting('capacity.teens'));
        $this->assertSame(40, $event->setting('capacity.adults'));
        $this->assertEquals(['grand_finale_time' => '17:30', 'ticket_note' => 'Hackathon teens need no ticket.', 'capacity' => ['teens' => 100]], $event->overrides);

        $timeline = collect(SiteContent::get('parents')['day'] ?? [])->pluck('what')->implode(' ');
        $this->assertStringContainsString('Grand Finale at 17:30', $timeline);
        $this->get('/register')->assertInertia(fn ($p) => $p->where('event.ticket_note', 'Hackathon teens need no ticket.'));

        // Back to the defaults clears the overrides.
        $this->actingAs($this->organiser())->put('/admin/settings', $this->payload());
        $this->assertNull(Event::current()->fresh()->overrides);
    }

    public function test_a_save_keeps_overrides_the_form_does_not_own_and_compares_with_the_events_base(): void
    {
        // Overrides from elsewhere (the event builder's challenge, DECISIONS 126) survive a settings save.
        $event = Event::current();
        $event->applyOverrides(['grand_finale_time' => '17:00', 'tracks' => [['key' => 'shape', 'label' => 'One', 'question' => '', 'deck' => 'shape']], 'consent' => ['self' => false]]);
        $this->actingAs($this->organiser())->put('/admin/settings', $this->payload(['consent_self' => true]))->assertSessionHasNoErrors();
        $this->assertEquals(['tracks' => [['key' => 'shape', 'label' => 'One', 'question' => '', 'deck' => 'shape']]], Event::current()->fresh()->overrides);

        // An event with its own base (DECISIONS 125) stores only what differs from that base.
        $event = Event::current()->fresh();
        $base = $event->baseSettings();
        $base['grand_finale_time'] = '19:15';
        $event->forceFill(['base' => $base, 'overrides' => null])->save();
        $event->applyOverrides([]);
        Event::use($event);
        $this->actingAs($this->organiser())->get('/admin/settings')
            ->assertInertia(fn ($p) => $p->where('fields.grand_finale_time.value', '19:15')->where('fields.grand_finale_time.default', '19:15'));
        $this->actingAs($this->organiser())->put('/admin/settings', $this->payload(['grand_finale_time' => '19:15']))->assertSessionHasNoErrors();
        $this->assertNull(Event::current()->fresh()->overrides);
    }

    public function test_new_weights_recalculate_stored_totals(): void
    {
        $score = Score::first();
        $criteria = config('event.criteria');
        $this->actingAs($this->organiser())->put('/admin/settings', $this->payload(['weight_impact' => 3]))->assertSessionHasNoErrors();

        $criteria['impact']['weight'] = 3;
        $this->assertSame(Score::weightedTotal($score->criteria, $criteria), $score->fresh()->total);
        $this->assertSame(3, Event::current()->setting('criteria.impact.weight'));
    }

    /** DECISIONS 109: the consent paths and the age of majority; a form without them leaves them alone. */
    public function test_consent_paths_can_be_switched(): void
    {
        $this->actingAs($this->organiser())->put('/admin/settings', $this->payload(['consent_school' => false, 'consent_self' => true, 'consent_age_of_majority' => 21]))
            ->assertSessionHasNoErrors();
        Event::forgetCurrent();
        $event = Event::current();
        $this->assertSame([false, true, 21], [$event->setting('consent.school'), $event->setting('consent.self'), $event->setting('consent.age_of_majority')]);
        $this->get('/school')->assertNotFound();

        $this->actingAs($this->organiser())->put('/admin/settings', $this->payload())->assertSessionHasNoErrors();
        Event::forgetCurrent();
        $this->assertSame([false, 21], [Event::current()->setting('consent.school'), Event::current()->setting('consent.age_of_majority')]);

        $this->actingAs($this->organiser())->put('/admin/settings', $this->payload(['consent_age_of_majority' => 12]))->assertSessionHasErrors('consent_age_of_majority');
    }

    public function test_bad_values_are_rejected(): void
    {
        $this->actingAs($this->organiser())->put('/admin/settings', $this->payload(['grand_finale_time' => '6pm', 'capacity_teens' => 0]))
            ->assertSessionHasErrors(['grand_finale_time', 'capacity_teens']);
        $zero = [];
        foreach (array_keys(config('event.criteria')) as $k) {
            $zero["weight_$k"] = 0;
        }
        $this->actingAs($this->organiser())->put('/admin/settings', $this->payload($zero))->assertSessionHasErrors('weights');
    }
}
