<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\LiveState;
use App\Models\Score;
use App\Models\User;
use App\Services\Judging;
use App\Services\RoomVote;
use App\Services\TeamDraw;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The event builder, stage 4 (ROADMAP-V5 B3, DECISIONS 129): criteria, panels, the pitch round, People's Choice, teams. */
class JudgingSetupTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->event = Event::current();
    }

    private function organiser(): User
    {
        $user = User::withRole('organiser')->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function list(array $keyed, bool $deck = true): array
    {
        return array_map(fn ($k, $c) => ['key' => $k, 'label' => $c['label'], 'hint' => $c['hint'] ?? '', 'weight' => $c['weight']] + ($deck ? ['lens' => $c['lens'] ?? 'all'] : []), array_keys($keyed), $keyed);
    }

    /** The page as it is sent back untouched, with $over on top. */
    private function payload(array $over = []): array
    {
        return array_merge([
            'panels' => [['key' => 'law', 'label' => Judging::LENSES['law']], ['key' => 'tech', 'label' => Judging::LENSES['tech']]],
            'criteria' => $this->list(config('event.criteria')),
            'pitch_criteria' => $this->list(config('event.pitch_criteria'), false),
            'shortlist' => 5, 'pitch_share' => 50, 'peoples_choice' => true,
            'team_min' => 1, 'team_max' => 8, 'adults_per_team' => 4, 'mentors_per_team' => 0, 'team_way' => 'random', 'team_mix' => 'mix',
        ], $over);
    }

    private function save(array $over = [])
    {
        return $this->actingAs($this->organiser())->post('/admin/event/judging', $this->payload($over));
    }

    private function fresh(): Event
    {
        Event::forgetCurrent();
        $event = Event::findOrFail($this->event->id);
        Event::use($event);

        return $event;
    }

    public function test_genalpha_reads_as_before_and_saving_the_page_unchanged_stores_nothing(): void
    {
        $this->actingAs($this->organiser())->get('/admin/event/judging')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Admin/Judging')
                ->where('panels', [['key' => 'law', 'label' => Judging::LENSES['law'], 'judges' => 0], ['key' => 'tech', 'label' => Judging::LENSES['tech'], 'judges' => 0]])
                ->has('criteria', 7)
                ->where('criteria.1', ['key' => 'rule', 'label' => 'The rule', 'hint' => config('event.criteria.rule.hint'), 'weight' => 1, 'lens' => 'law', 'scored' => Score::query()->where('round', '!=', 'pitch')->count()])
                ->has('pitchCriteria', 3)
                ->where('shortlist', 5)->where('pitchShare', 50)->where('peoplesChoice', true)
                ->where('teams', ['min' => 1, 'max' => 8, 'adults' => 4, 'mentors' => 0, 'way' => 'random', 'mix' => 'mix']));

        $this->save()->assertSessionHasNoErrors()->assertSessionHas('success', 'Nothing to save: judging and teams are as they were.');
        $this->assertNull($this->fresh()->overrides);
    }

    public function test_new_weights_and_criteria_recalculate_stored_totals(): void
    {
        $before = Score::first()->total;
        $criteria = $this->list(config('event.criteria'));
        $criteria[4]['weight'] = 3; // impact
        $criteria[] = ['key' => 'joy', 'label' => 'Joy', 'hint' => 'Would children love it?', 'weight' => 2, 'lens' => 'all'];
        $this->save(['criteria' => $criteria])->assertSessionHasNoErrors()->assertSessionHas('success', 'Judging and teams saved.');

        $event = $this->fresh();
        $this->assertIsList($event->overrides['criteria'], 'Stored whole, so a removed criterion stays removed');
        $this->assertSame(3, $event->setting('criteria.impact.weight'));
        $this->assertSame(['label' => 'Joy', 'weight' => 2, 'lens' => 'all', 'hint' => 'Would children love it?'], $event->setting('criteria.joy'));
        $score = Score::first();
        $this->assertSame(Score::weightedTotal($score->criteria, array_intersect_key($event->setting('criteria'), $score->criteria)), $score->total, 'Over the criteria it scored');
        $this->assertNotSame($before, $score->total);
        $this->assertArrayHasKey('joy', Judging::criteriaFor($event, null));
    }

    public function test_a_scored_criterion_stays_and_an_unscored_one_can_go(): void
    {
        $without = array_values(array_filter($this->list(config('event.criteria')), fn ($c) => $c['key'] !== 'innovation'));
        $n = Score::query()->count();
        $this->save(['criteria' => $without])->assertSessionHasErrors(['criteria' => "{$n} scores use “Innovative approach”, so it stays."]);

        Score::query()->get()->each(fn ($s) => $s->update(['criteria' => array_diff_key($s->criteria, ['innovation' => 1])]));
        $this->save(['criteria' => $without])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('innovation', $this->fresh()->setting('criteria'));
        $this->assertCount(6, $this->fresh()->setting('criteria'));

        $zero = array_map(fn ($c) => [...$c, 'weight' => 0], $without);
        $this->save(['criteria' => $zero])->assertSessionHasErrors(['criteria' => 'At least one criterion needs a weight above 0.']);
    }

    public function test_panels_decide_what_each_judge_scores(): void
    {
        $judge = User::withRole('judge')->firstOrFail();
        $judge->forceFill(['judge_lens' => 'law'])->save();
        // The prototype and feasibility, the tech panel's, become the design panel's.
        $criteria = array_map(fn ($c) => $c['lens'] === 'tech' ? [...$c, 'lens' => 'design'] : $c, $this->list(config('event.criteria')));
        $panels = [['key' => 'law', 'label' => 'Lawyers'], ['key' => 'design', 'label' => 'Designers']];

        $noLaw = array_map(fn ($c) => $c['lens'] === 'law' ? [...$c, 'lens' => 'all'] : $c, $criteria);
        $this->save(['panels' => [['key' => 'design', 'label' => 'Designers']], 'criteria' => $noLaw])
            ->assertSessionHasErrors(['panels' => '1 judge is on Law (legal judges). Move them on Staff accounts first, or keep the panel.']);
        $this->save(['panels' => $panels, 'criteria' => [...$criteria, ['key' => 'x', 'label' => 'X', 'weight' => 1, 'lens' => 'tech']]])
            ->assertSessionHasErrors(['criteria.7.lens' => 'Pick a panel this event has, or everyone.']);

        $this->save(['panels' => $panels, 'criteria' => $criteria])->assertSessionHasNoErrors();
        $event = $this->fresh();
        $this->assertSame(['law' => 'Lawyers', 'design' => 'Designers'], Judging::panels($event));
        $this->assertSame(['alignment', 'rule', 'impact', 'innovation', 'child_centred'], array_keys(Judging::criteriaFor($event, $judge)));
        $judge->forceFill(['judge_lens' => 'design'])->save();
        $this->assertSame(['alignment', 'build', 'feasibility', 'impact', 'innovation', 'child_centred'], array_keys(Judging::criteriaFor($event, $judge)));
        $judge->forceFill(['judge_lens' => 'tech'])->save();
        $this->assertCount(7, Judging::criteriaFor($event, $judge), 'A panel this event does not have scores everything');

        $this->actingAs($this->organiser())->get('/admin/staff')->assertInertia(fn (Assert $p) => $p->where('lenses', [['value' => 'law', 'label' => 'Lawyers'], ['value' => 'design', 'label' => 'Designers']]));
        $this->actingAs($this->organiser())->withSession(['auth.password_confirmed_at' => time()])->put("/admin/staff/{$judge->id}", ['name' => $judge->name, 'role' => 'judge', 'judge_lens' => 'tech'])->assertSessionHasErrors('judge_lens');

        // No panels: every judge scores everything.
        $judge->forceFill(['judge_lens' => null])->save();
        $this->save(['panels' => [], 'criteria' => array_map(fn ($c) => [...$c, 'lens' => 'all'], $criteria)])->assertSessionHasNoErrors();
        $this->assertSame([], Judging::panels($this->fresh()));
    }

    public function test_the_pitch_round_is_the_events_own(): void
    {
        $pitch = [['key' => 'story', 'label' => 'Tells a story', 'hint' => '', 'weight' => 2]];
        $this->save(['shortlist' => 3, 'pitch_share' => 40, 'pitch_criteria' => $pitch])->assertSessionHasNoErrors(); // no pitch is scored yet
        $event = $this->fresh();
        $this->assertSame(3, $event->setting('shortlist'));
        $this->assertSame(0.4, $event->setting('pitch_share'));
        $this->assertSame(['story' => ['label' => 'Tells a story', 'weight' => 2]], Judging::criteriaFor($event, null, 'pitch'));
        $this->actingAs($this->organiser())->post('/admin/results/shortlist', ['teams' => $event->teams()->take(4)->pluck('id')->all()])->assertSessionHasErrors(['teams' => 'Pick at most 3 teams.']);
    }

    public function test_peoples_choice_can_be_switched_off(): void
    {
        LiveState::for($this->event)->update(['peoples_choice' => 'open']);
        $this->assertSame('open', RoomVote::states($this->event)['peoplesChoice']);

        $this->save(['peoples_choice' => false])->assertSessionHasNoErrors();
        $event = $this->fresh();
        $this->assertFalse($event->peoplesChoiceOn());
        $this->assertSame('off', RoomVote::states($event)['peoplesChoice'], 'Off on every screen, whatever Live says');
        $this->actingAs($this->organiser())->post('/admin/live/votes', ['vote' => 'peoples_choice', 'state' => 'open'])
            ->assertSessionHas('error', "People's Choice is switched off for this event, on Judging and teams.");
        $this->actingAs($this->organiser())->get('/admin/live')->assertInertia(fn (Assert $p) => $p->where('votes.peoplesChoiceOn', false));
    }

    public function test_teams_are_made_the_events_way_with_its_mentors_per_team(): void
    {
        foreach (range(1, 12) as $i) {
            User::factory()->create(['role' => 'mentor', 'name' => "Mentor $i"]);
        }
        $this->save(['team_min' => 2, 'team_max' => 5, 'adults_per_team' => 2, 'mentors_per_team' => 1, 'team_way' => 'groups', 'team_mix' => 'keep'])->assertSessionHasNoErrors();
        $event = $this->fresh();
        $this->assertSame(['min' => 2, 'max' => 5], $event->setting('team_size'));

        $this->actingAs($this->organiser())->get('/admin/teams')->assertInertia(fn (Assert $p) => $p
            ->where('drawDefaults', ['way' => 'groups', 'mix' => 'keep'])->where('teamSize', ['min' => 2, 'max' => 5])->where('adultsPerTeam', 2));

        $result = app(TeamDraw::class)->run($event, true, 7);
        $mentors = User::withRole('mentor')->whereNull('disabled_at')->get();
        $this->assertGreaterThan($result['teams'], $mentors->count(), 'More mentors than teams, so some are left over');
        $this->assertSame($result['teams'], $result['mentors']);
        $this->assertSame(1, $mentors->whereNotNull('team_id')->countBy('team_id')->max());
        $this->assertCount($mentors->count() - $result['teams'], $mentors->whereNull('team_id'));

        $this->save(['team_min' => 6, 'team_max' => 5])->assertSessionHasErrors(['team_max' => 'The largest team cannot be smaller than the smallest.']);
    }

    public function test_weights_set_on_event_settings_before_come_across(): void
    {
        $this->event->applyOverrides(['criteria' => ['impact' => ['weight' => 3]]]); // how Event settings kept them
        $this->actingAs($this->organiser())->get('/admin/event/judging')->assertInertia(fn (Assert $p) => $p->where('criteria.4.weight', 3));

        $criteria = $this->list(config('event.criteria'));
        $criteria[4]['weight'] = 3;
        $this->save(['criteria' => $criteria])->assertSessionHasNoErrors();
        $event = $this->fresh();
        $this->assertSame(3, $event->setting('criteria.impact.weight'));
        $this->assertSame(config('event.criteria.impact.label'), $event->setting('criteria.impact.label'));
        $this->assertIsList($event->overrides['criteria']);
    }

    public function test_only_organisers(): void
    {
        $judge = User::withRole('judge')->firstOrFail();
        $this->actingAs($judge)->get('/admin/event/judging')->assertForbidden();
        $this->actingAs($judge)->post('/admin/event/judging', $this->payload())->assertForbidden();
    }
}
