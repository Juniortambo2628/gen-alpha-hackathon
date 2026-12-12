<?php

namespace Tests\Feature;

use App\Models\CalibrationScore;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Services\Judging;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JudgingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function judge(int $n = 1): User
    {
        return User::where('email', "judge$n@example.org")->first()
            ?? User::factory()->create(['email' => "judge$n@example.org", 'name' => "Judge $n", 'role' => 'judge']);
    }

    private function criteria(int $value, array $override = []): array
    {
        return array_merge(array_fill_keys(array_keys(config('event.criteria')), $value), $override);
    }

    public function test_judges_see_each_teams_deck_with_word_counts(): void
    {
        $this->actingAs($this->judge())->get('/judge')->assertOk()->assertInertia(fn ($p) => $p
            ->component('Judge/Score')
            ->where('rounds.deck.teams.0.deck.title', 'The Rule Rewriters')
            ->where('rounds.deck.teams.0.deck.steps', 7)
            ->has('rounds.deck.teams.0.deck.answers.rule.rule.words')
            ->where('rounds.deck.teams.0.deck.template.steps.2.fields.1.words', 40)
            ->where('calibration.deck.team.label', 'Practice deck'));
    }

    public function test_the_practice_deck_shows_an_answer_over_its_limit(): void
    {
        $deck = Judging::calibrationDeck();
        $this->assertSame(7, $deck['done']);
        $over = false;
        foreach ($deck['template']['steps'] as $step) {
            foreach ($step['fields'] as $f) {
                if (! empty($f['words']) && ($deck['answers']->{$step['key']}[$f['key']]['words'] ?? 0) > $f['words']) {
                    $over = true;
                }
            }
        }
        $this->assertTrue($over, 'The practice deck should show what an over-limit answer looks like.');
        $this->assertSame('Stranger Check', json_decode($deck['answers']->build['app']['value'], true)['feature']);
        $this->assertSame(2, json_decode($deck['answers']->build['screen1']['value'], true)['blocks'][1]['to'], 'The practice app links its screens');
    }

    public function test_a_judge_sees_the_panel_spread_only_after_scoring_the_practice_deck(): void
    {
        $this->actingAs($this->judge(1))->post('/judge/calibration', ['criteria' => $this->criteria(4)])->assertRedirect();

        $this->actingAs($this->judge(2))->get('/judge')->assertInertia(fn ($p) => $p->where('calibration.spread', null)->where('calibration.score', null));
        $this->actingAs($this->judge(2))->post('/judge/calibration', ['criteria' => $this->criteria(2)])->assertRedirect();
        $this->actingAs($this->judge(2))->get('/judge')->assertInertia(fn ($p) => $p
            ->where('calibration.judges', 2)
            ->where('calibration.spread.impact.min', 2)
            ->where('calibration.spread.impact.max', 4)
            ->missing('calibration.spread.impact.names'));

        // Scoring again updates, never duplicates.
        $this->actingAs($this->judge(2))->post('/judge/calibration', ['criteria' => $this->criteria(3)]);
        $this->assertSame(2, CalibrationScore::count());
    }

    public function test_practice_scores_never_count_in_results(): void
    {
        $before = Score::query()->count();
        $results = fn () => $this->actingAs(User::where('role', 'organiser')->first())->get('/admin/results')->viewData('page')['props']['rows'];
        $rowsBefore = collect($results())->map(fn ($r) => [$r['label'], $r['average'], $r['judges']])->all();

        $this->actingAs($this->judge())->post('/judge/calibration', ['criteria' => $this->criteria(1)]);
        $this->assertSame($before, Score::query()->count());
        $this->assertSame($rowsBefore, collect($results())->map(fn ($r) => [$r['label'], $r['average'], $r['judges']])->all());
        $this->actingAs(User::where('role', 'organiser')->first())->get('/admin/results')
            ->assertInertia(fn ($p) => $p->where('calibration.judges.0.name', 'Judge 1'));
    }

    public function test_only_judges_score_the_practice_deck_and_every_criterion_is_needed(): void
    {
        $this->post('/judge/calibration', ['criteria' => $this->criteria(3)])->assertRedirect('/login');
        $this->actingAs(User::where('role', 'mentor')->first())->post('/judge/calibration', ['criteria' => $this->criteria(3)])->assertForbidden();
        $missing = $this->criteria(3);
        array_pop($missing);
        $this->actingAs($this->judge())->post('/judge/calibration', ['criteria' => $missing])->assertSessionHasErrors();
        $this->actingAs($this->judge())->post('/judge/calibration', ['criteria' => $this->criteria(6)])->assertSessionHasErrors();
        $this->assertSame(0, CalibrationScore::count());
    }

    public function test_results_flag_judges_two_or_more_points_apart(): void
    {
        $team = Team::where('number', 6)->firstOrFail();
        Score::where('team_id', $team->id)->delete();
        foreach ([[1, $this->criteria(3, ['impact' => 2])], [2, $this->criteria(4, ['impact' => 4])]] as [$n, $c]) {
            $this->actingAs($this->judge($n))->post('/judge/scores', ['team_id' => $team->id, 'criteria' => $c])->assertRedirect();
        }
        $row = fn () => collect($this->actingAs(User::where('role', 'organiser')->first())->get('/admin/results')->viewData('page')['props']['rows'])
            ->firstWhere('label', $team->label());

        // 3 vs 4 is close; impact 2 vs 4 is far apart.
        $this->assertSame(['impact'], array_column($row()['alerts'], 'key'));
        $this->assertSame(2, $row()['alerts'][0]['min']);
        $this->assertSame(4, $row()['alerts'][0]['max']);

        $this->actingAs($this->judge(1))->post('/judge/scores', ['team_id' => $team->id, 'criteria' => $this->criteria(4, ['impact' => 3])]);
        $this->assertSame([], $row()['alerts']);
    }

    public function test_the_spread_threshold_is_an_event_setting(): void
    {
        $criteria = config('event.criteria');
        $scores = collect([$this->criteria(3), $this->criteria(4)]);
        $this->assertSame([], Judging::alerts($scores, $criteria, 2));
        $this->assertCount(count($criteria), Judging::alerts($scores, $criteria, 1));
    }

    public function test_reset_clears_practice_scores(): void
    {
        config(['genalpha.seed_demo_data' => false]);
        $this->actingAs($this->judge())->post('/judge/calibration', ['criteria' => $this->criteria(3)]);
        $this->artisan('genalpha:reset-registrations', ['--force' => true])->assertSuccessful();
        $this->assertSame(0, CalibrationScore::count());
    }
}
