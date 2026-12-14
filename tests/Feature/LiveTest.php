<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Support\ContentSync;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Carbon::setTestNow('2026-12-13 09:30:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function organiser(): User
    {
        return User::where('role', 'organiser')->first();
    }

    private function control(string $action)
    {
        return $this->actingAs($this->organiser())->post("/admin/live/$action");
    }

    private function state(): array
    {
        return $this->getJson('/live/state')->assertOk()->json();
    }

    public function test_the_clock_is_idle_until_an_organiser_starts_it(): void
    {
        $s = $this->state();
        $this->assertSame('idle', $s['status']);
        $this->assertNull($s['phase']);
        $this->assertSame([], $s['unlocked']);
    }

    public function test_start_runs_phase_one_and_counts_down_from_server_time(): void
    {
        $this->control('start')->assertRedirect();
        $first = config('event.run_of_show')[0];

        $s = $this->state();
        $this->assertSame('running', $s['status']);
        $this->assertSame(0, $s['phaseIndex']);
        $this->assertSame($first['title'], $s['phase']['title']);
        $this->assertSame($first['minutes'] * 60, $s['remaining']);

        Carbon::setTestNow(now()->addSeconds(90));
        $this->assertSame($first['minutes'] * 60 - 90, $this->state()['remaining']);
    }

    public function test_pause_freezes_the_clock_everywhere_and_resume_carries_on(): void
    {
        $this->control('start');
        Carbon::setTestNow(now()->addSeconds(60));
        $this->control('pause');
        $left = $this->state()['remaining'];
        $this->assertSame('paused', $this->state()['status']);

        Carbon::setTestNow(now()->addMinutes(5));
        $this->assertSame($left, $this->state()['remaining'], 'Paused time must not run.');

        $this->control('start');
        $this->assertSame('running', $this->state()['status']);
        $this->assertSame($left, $this->state()['remaining']);
        Carbon::setTestNow(now()->addSeconds(10));
        $this->assertSame($left - 10, $this->state()['remaining']);
    }

    public function test_extend_adds_two_minutes_and_time_can_run_over(): void
    {
        $this->control('start');
        $this->control('extend');
        $minutes = config('event.run_of_show')[0]['minutes'];
        $this->assertSame($minutes * 60 + 120, $this->state()['remaining']);

        Carbon::setTestNow(now()->addMinutes($minutes + 3));
        $this->assertSame(-60, $this->state()['remaining']);
        $this->assertSame('running', $this->state()['status'], 'The clock never moves on by itself.');
    }

    public function test_next_and_back_move_between_phases_and_unlocks_accumulate(): void
    {
        $phases = config('event.run_of_show');
        $this->control('start');
        $this->control('next');
        $this->control('next');
        $s = $this->state();
        $this->assertSame(2, $s['phaseIndex']);
        $this->assertSame($phases[2]['minutes'] * 60, $s['remaining'], 'A new phase starts with a full clock.');
        $this->assertTrue($s['phase']['bonus']);
        $this->assertEqualsCanonicalizing(['rate', 'team', 'problem'], $s['unlocked']);

        $this->control('back');
        $this->assertSame(1, $this->state()['phaseIndex']);
        $this->assertSame(['rate'], $this->state()['unlocked']);

        // Past the last phase the session is finished and everything stays unlocked.
        foreach (range(1, count($phases)) as $_) {
            $this->control('next');
        }
        $s = $this->state();
        $this->assertSame('finished', $s['status']);
        $this->assertContains('line', $s['unlocked']);
        $this->control('next')->assertSessionHas('error');
    }

    public function test_reset_returns_every_screen_to_not_started(): void
    {
        $this->control('start');
        $this->control('next');
        $this->control('reset');
        $this->assertSame('idle', $this->state()['status']);
    }

    public function test_only_organisers_control_the_clock(): void
    {
        foreach (['judge', 'mentor'] as $role) {
            $this->actingAs(User::where('role', $role)->first())->post('/admin/live/start')->assertForbidden();
            $this->actingAs(User::where('role', $role)->first())->get('/admin/live')->assertForbidden();
        }
        auth()->logout();
        $this->post('/admin/live/start')->assertRedirect('/login');
        $this->assertSame('idle', $this->state()['status']);

        $this->control('explode')->assertSessionHasErrors('action');
        $this->actingAs($this->organiser())->get('/admin/live')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/Live')->has('phases', count(config('event.run_of_show'))));
    }

    public function test_the_state_feed_is_small_cacheable_and_has_no_personal_data(): void
    {
        $this->control('start');
        auth()->logout();
        $res = $this->getJson('/live/state')->assertOk();
        $this->assertStringContainsString('max-age=2', $res->headers->get('Cache-Control'));
        $this->assertEmpty($res->headers->getCookies(), 'The clock feed must not start a session.');
        $this->assertEqualsCanonicalizing(
            ['status', 'version', 'phaseIndex', 'phaseCount', 'phase', 'next', 'duration', 'remaining', 'unlocked', 'warningSeconds'],
            array_keys($res->json()),
        );
        $this->assertLessThan(1024, strlen($res->getContent()));
    }

    public function test_the_wall_gets_the_clock(): void
    {
        config(['genalpha.wall_token' => str_repeat('a', 32)]);
        $this->control('start');
        $this->get('/wall/'.str_repeat('a', 32))->assertOk()
            ->assertInertia(fn ($p) => $p->where('live.status', 'running')->where('live.phaseIndex', 0));
    }

    public function test_organisers_can_edit_the_run_of_show_and_it_survives_the_deploy_sync(): void
    {
        $phases = [
            ['key' => 'welcome', 'title' => 'Hello', 'minutes' => 5, 'unlocks' => [], 'bonus' => false],
            ['key' => '', 'title' => 'Everything at once', 'minutes' => 60, 'unlocks' => ['rate', 'team'], 'bonus' => true],
        ];
        $payload = [
            'ticket_note' => config('event.ticket_note'), 'grand_finale_time' => '18:00', 'toto_tank_time' => '16:45',
            'capacity_teens' => 80, 'capacity_adults' => 40, 'capacity_teams' => 10, 'phases' => $phases,
        ];
        foreach (array_keys(config('event.criteria')) as $k) {
            $payload["weight_$k"] = 1;
        }
        $this->actingAs($this->organiser())->put('/admin/settings', $payload)->assertSessionHasNoErrors();

        ContentSync::run();
        $saved = Event::current()->phases();
        $this->assertCount(2, $saved, 'A shorter list replaces the default, it does not merge into it.');
        $this->assertSame('phase_2', $saved[1]['key']);
        $this->assertSame(60, $saved[1]['minutes']);

        // Bad input is refused.
        $bad = $payload;
        $bad['phases'] = [['title' => '', 'minutes' => 0, 'unlocks' => ['delete-everything']]];
        $this->actingAs($this->organiser())->put('/admin/settings', $bad)
            ->assertSessionHasErrors(['phases.0.title', 'phases.0.minutes', 'phases.0.unlocks.0']);
        $bad['phases'] = [];
        $this->actingAs($this->organiser())->put('/admin/settings', $bad)->assertSessionHasErrors('phases');

        // A clock left on a phase that no longer exists reads as finished, not as an error.
        $this->control('start');
        $this->control('next');
        $this->control('next');
        $this->assertSame('finished', $this->state()['status']);
    }

    /** ROADMAP-V5 A4: Next asks first when teams have not finished what the phase opened. */
    public function test_open_work_lists_teams_that_have_not_finished_the_phase(): void
    {
        $event = Event::current();
        $teams = $event->teams()->whereHas('members')->get();
        $this->assertNotEmpty($teams, 'demo data has teams with members');

        $this->actingAs($this->organiser())->getJson('/admin/live/open-work')->assertOk()->assertExactJson([]);
        $this->control('start'); // welcome opens nothing to finish
        $this->actingAs($this->organiser())->getJson('/admin/live/open-work')->assertExactJson([]);

        $this->control('next'); // the warm-up: rate the rules
        $open = $this->actingAs($this->organiser())->getJson('/admin/live/open-work')->json();
        $this->assertSame($teams->count(), $open['of']);
        $this->assertSame($teams->filter->rates()->filter(fn ($t) => ! $t->ratings()->exists())->count(), $open['teams']);

        $this->control('next'); // team name and problem
        $before = $this->actingAs($this->organiser())->getJson('/admin/live/open-work')->json();
        $this->assertGreaterThan(0, $before['teams']);
        $team = $teams->first(fn ($t) => \App\Models\DeckAnswer::where('team_id', $t->id)->whereIn('step', ['team', 'problem'])->count() < 3);
        foreach (\App\Services\Deck::template($team->stream)['steps'] as $step) {
            if (! in_array($step['key'], ['team', 'problem'], true)) {
                continue;
            }
            foreach ($step['fields'] as $f) {
                \App\Models\DeckAnswer::updateOrCreate(['team_id' => $team->id, 'step' => $step['key'], 'field' => $f['key']], ['value' => $f['options'][0] ?? 'Some words']);
            }
        }
        $open = $this->actingAs($this->organiser())->getJson('/admin/live/open-work')->json();
        $this->assertSame($before['teams'] - 1, $open['teams']);
        $this->assertNotEmpty($before['what']);
    }

    public function test_only_organisers_see_open_work_and_get_the_clock_on_every_page(): void
    {
        $this->actingAs(User::where('role', 'judge')->first())->getJson('/admin/live/open-work')->assertForbidden();
        $this->control('start');
        $this->actingAs($this->organiser())->get('/admin/teams')->assertInertia(fn ($p) => $p
            ->where('liveClock.state.status', 'running')
            ->has('liveClock.phases', count(config('event.run_of_show')))
            ->where('liveClock.phases.0.title', config('event.run_of_show')[0]['title']));
        $this->actingAs(User::where('role', 'judge')->first())->get('/judge')->assertInertia(fn ($p) => $p->where('liveClock', null));
    }
}
