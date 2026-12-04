<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Services\TeamDraw;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScoringTest extends TestCase
{
    use RefreshDatabase;

    private array $equal = [
        'a' => ['label' => 'A', 'weight' => 1], 'b' => ['label' => 'B', 'weight' => 1], 'c' => ['label' => 'C', 'weight' => 1],
        'd' => ['label' => 'D', 'weight' => 1], 'e' => ['label' => 'E', 'weight' => 1], 'f' => ['label' => 'F', 'weight' => 1],
    ];

    public function test_weighted_total_equal_weights(): void
    {
        $this->assertSame(100.0, Score::weightedTotal(array_fill_keys(array_keys($this->equal), 5), $this->equal));
        $this->assertSame(20.0, Score::weightedTotal(array_fill_keys(array_keys($this->equal), 1), $this->equal));
        // 4+5+3+4+5+4 = 25 / 30 = 83.3 (the mockup shows 83)
        $this->assertSame(83.3, Score::weightedTotal(['a' => 4, 'b' => 5, 'c' => 3, 'd' => 4, 'e' => 5, 'f' => 4], $this->equal));
    }

    public function test_weighted_total_uneven_weights(): void
    {
        $w = ['x' => ['label' => 'X', 'weight' => 3], 'y' => ['label' => 'Y', 'weight' => 1]];
        // (3 * 5/5 + 1 * 1/5) / 4 = 0.8
        $this->assertSame(80.0, Score::weightedTotal(['x' => 5, 'y' => 1], $w));
    }

    public function test_judge_submits_and_updates_one_score_per_team(): void
    {
        $this->seed(DemoSeeder::class);
        $judge = User::where('email', 'judge@genalpha.okjtech.co.ke')->first();
        $team = Team::orderBy('number')->get()[4];
        $criteria = array_fill_keys(array_keys(Event::current()->setting('criteria')), 5);

        $this->actingAs($judge)->post('/judge/scores', ['team_id' => $team->id, 'criteria' => $criteria, 'comment' => 'Great'])->assertRedirect();
        $this->assertSame(100.0, Score::where('team_id', $team->id)->where('user_id', $judge->id)->first()->total);

        $criteria['alignment'] = 1;
        $this->actingAs($judge)->post('/judge/scores', ['team_id' => $team->id, 'criteria' => $criteria]);
        $this->assertSame(1, Score::where('team_id', $team->id)->where('user_id', $judge->id)->count());
        $this->assertSame(86.7, Score::where('team_id', $team->id)->where('user_id', $judge->id)->first()->total);
    }

    public function test_score_out_of_range_rejected(): void
    {
        $this->seed(DemoSeeder::class);
        $judge = User::where('role', 'judge')->first();
        $criteria = array_fill_keys(array_keys(Event::current()->setting('criteria')), 6);
        $this->actingAs($judge)->post('/judge/scores', ['team_id' => Team::first()->id, 'criteria' => $criteria])->assertSessionHasErrors();
    }

    public function test_team_count_keeps_sizes_between_6_and_8(): void
    {
        foreach ([6 => 1, 8 => 1, 9 => 2, 14 => 2, 16 => 2, 17 => 3, 41 => 6, 80 => 10] as $teens => $teams) {
            $this->assertSame($teams, TeamDraw::teamCount($teens, 6, 8), "$teens teens");
        }
    }

    public function test_draw_assigns_checked_in_teens_only(): void
    {
        $this->seed(DemoSeeder::class);
        $event = Event::current();
        $event->registrations()->where('role', 'teen')->where('status', 'confirmed')->limit(20)->update(['status' => 'checked_in']);
        $result = app(TeamDraw::class)->run($event, false, 7);
        $this->assertSame(3, $result['teams']);
        $this->assertSame(20, $event->registrations()->where('role', 'teen')->whereNotNull('team_id')->count());
        $this->assertSame(0, $event->registrations()->where('status', 'pending_consent')->whereNotNull('team_id')->count());
    }
}
