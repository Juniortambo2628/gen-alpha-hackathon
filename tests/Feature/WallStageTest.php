<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The live wall as a stage screen (ROADMAP-V5 A6, DECISIONS 114). */
class WallStageTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'wall-stage-token';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Event::current()->forceFill(['wall_token' => self::TOKEN])->save();
        Carbon::setTestNow('2026-12-13 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function organiser(): User
    {
        return User::withRole('organiser')->firstOrFail();
    }

    private function wall(): array
    {
        Cache::flush();

        return $this->get('/wall/'.self::TOKEN.'/data')->assertOk()->json();
    }

    public function test_the_wall_starts_on_auto_with_no_team(): void
    {
        $d = $this->wall();
        $this->assertSame('auto', $d['stage']['scene']);
        $this->assertNull($d['stage']['team']);
        $this->assertNull($d['stage']['pitch']['remaining']);
        $this->assertNull($d['spotlight']);
    }

    public function test_an_organiser_picks_a_scene_and_it_is_audited(): void
    {
        $this->actingAs($this->organiser())->post('/admin/live/wall', ['scene' => 'leaderboard'])->assertRedirect();
        $this->assertSame('leaderboard', $this->wall()['stage']['scene']);
        $this->assertTrue(AuditLog::where('action', 'wall.scene')->exists());

        $this->actingAs($this->organiser())->post('/admin/live/wall', ['scene' => 'fireworks'])->assertSessionHasErrors('scene');
        $this->assertSame('leaderboard', $this->wall()['stage']['scene']);
    }

    public function test_only_organisers_drive_the_wall(): void
    {
        $this->post('/admin/live/wall', ['scene' => 'clock'])->assertRedirect('/login');
        foreach (['mentor', 'judge'] as $role) {
            $this->actingAs(User::withRole($role)->firstOrFail())->post('/admin/live/wall', ['scene' => 'clock'])->assertForbidden();
        }
        $this->assertSame('auto', $this->wall()['stage']['scene']);
    }

    public function test_the_spotlight_shows_one_teams_deck_with_codes_never_names(): void
    {
        $team = Event::current()->teams()->orderBy('number')->firstOrFail();
        $this->actingAs($this->organiser())->post('/admin/live/wall', ['scene' => 'spotlight', 'team_id' => $team->id])->assertRedirect();

        $d = $this->wall();
        $this->assertSame($team->id, $d['stage']['team']['id']);
        $this->assertSame($team->id, $d['spotlight']['team']['id']);
        $this->assertNotEmpty($d['spotlight']['template']['steps']);

        $json = json_encode($d);
        foreach (Registration::whereNotNull('first_name')->where('first_name', '!=', '')->get() as $r) {
            $this->assertStringNotContainsString($r->first_name, $json);
        }
    }

    public function test_a_team_from_another_event_cannot_be_put_on_the_wall(): void
    {
        $this->actingAs($this->organiser())->post('/admin/live/wall', ['scene' => 'spotlight', 'team_id' => 999999])->assertSessionHasErrors('team_id');
    }

    public function test_the_pitch_timer_counts_from_the_server_and_a_new_team_stops_it(): void
    {
        [$a, $b] = Event::current()->teams()->orderBy('number')->take(2)->get()->all();
        $org = $this->organiser();
        $this->actingAs($org)->post('/admin/live/wall', ['team_id' => $a->id, 'pitch' => 'start'])->assertRedirect();

        $d = $this->wall();
        $this->assertSame('pitch', $d['stage']['scene'], 'Starting the timer puts the pitch on the wall');
        $this->assertSame(180, $d['stage']['pitch']['seconds']);
        $this->assertSame(180, $d['stage']['pitch']['remaining']);

        Carbon::setTestNow(now()->addSeconds(50));
        $this->assertSame(130, $this->wall()['stage']['pitch']['remaining']);

        $this->actingAs($org)->post('/admin/live/wall', ['team_id' => $b->id])->assertRedirect();
        $d = $this->wall();
        $this->assertSame($b->id, $d['stage']['team']['id']);
        $this->assertNull($d['stage']['pitch']['remaining']);

        $this->actingAs($org)->post('/admin/live/wall', ['pitch' => 'start']);
        $this->actingAs($org)->post('/admin/live/wall', ['pitch' => 'reset']);
        $this->assertNull($this->wall()['stage']['pitch']['remaining']);
    }

    public function test_progress_counts_teams_and_the_word_cloud_skips_small_words(): void
    {
        $event = Event::current();
        $team = $event->teams()->orderBy('number')->firstOrFail();
        DeclarationLine::query()->delete();
        DeclarationLine::create(['team_id' => $team->id, 'text' => 'We ask that apps explain privacy and privacy settings to children', 'approved' => true, 'approved_at' => now()]);
        DeclarationLine::create(['team_id' => $team->id, 'text' => 'We ask that children are asked first', 'approved' => true, 'approved_at' => now()]);
        DeclarationLine::create(['team_id' => $team->id, 'text' => 'Hidden secret words here', 'approved' => false]);

        $d = $this->wall();
        $p = $d['progress'];
        $this->assertSame($event->teams()->count(), $p['teams']);
        $this->assertCount($p['teams'], $p['perTeam']);
        $this->assertLessThanOrEqual($p['teams'], $p['ideas']);
        $this->assertLessThanOrEqual($p['teams'], $p['decks']);

        $words = collect($d['words'])->pluck('n', 'word');
        $this->assertSame(2, $words['privacy']);
        $this->assertSame(2, $words['children']);
        foreach (['we', 'ask', 'that', 'and', 'to', 'are'] as $small) {
            $this->assertArrayNotHasKey($small, $words->all());
        }
        $this->assertArrayNotHasKey('secret', $words->all(), 'Only approved lines make the cloud');
    }

    public function test_organisers_get_the_wall_controls_on_every_page(): void
    {
        $this->actingAs($this->organiser())->get('/admin/teams')->assertOk()
            ->assertInertia(fn ($page) => $page->where('liveClock.wall.scene', 'auto')->has('liveClock.wall.scenes', 10)->has('liveClock.wall.teams'));
    }

    public function test_the_walls_data_reads_the_same_from_the_cache(): void
    {
        config(['genalpha.wall_cache_seconds' => 30]);
        $event = Event::current();
        $team = $event->teams()->firstOrFail();
        \App\Models\DeclarationLine::create(['team_id' => $team->id, 'text' => 'Ask us before you use our photos.', 'approved' => true, 'approved_at' => now()]);

        $fresh = json_encode(\App\Services\WallData::payload($event));
        $this->assertStringContainsString('Ask us before you use our photos.', $fresh);
        $this->assertSame($fresh, json_encode(\App\Services\WallData::payload($event)));
    }
}
