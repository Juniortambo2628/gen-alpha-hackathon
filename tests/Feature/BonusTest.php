<?php

namespace Tests\Feature;

use App\Models\BonusEntry;
use App\Models\DeckAnswer;
use App\Models\Event;
use App\Models\IdeaCard;
use App\Models\LiveState;
use App\Models\PhaseLog;
use App\Models\Registration;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Services\Bonus;
use App\Services\Deck;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BonusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function team(int $number): Team
    {
        return Event::current()->teams()->where('number', $number)->firstOrFail();
    }

    private function joinTeam(Team $team, int $nth = 0): Registration
    {
        $teen = $team->teens()->orderBy('code')->get()[$nth];
        $teen->forceFill(['status' => 'checked_in'])->issuePass();
        $teen->save();
        $this->post("/pass/{$teen->qr_token}/join")->assertRedirect('/team');

        return $teen;
    }

    /** Moves the clock to the phase with this key. */
    private function goTo(string $key): void
    {
        $event = Event::current();
        $live = LiveState::for($event);
        $phases = $event->phases();
        $n = count($phases);
        $live->apply('start', $n);
        $target = collect($phases)->search(fn ($p) => $p['key'] === $key);
        for ($k = 0; $k < $target; $k++) {
            $live->apply('next', $n);
        }
        $live->refresh();
    }

    private function clearDeck(Team $team): void
    {
        DeckAnswer::where('team_id', $team->id)->delete();
        BonusEntry::where('team_id', $team->id)->delete();
    }

    /** Fills every box of a step directly, with words inside the limit. */
    private function fillStep(Team $team, array $step, ?\DateTimeInterface $at = null): void
    {
        foreach ($step['fields'] as $f) {
            $value = in_array($f['kind'], ['choice', 'clause'], true) ? $f['options'][0] : 'Short answer';
            DeckAnswer::updateOrCreate(
                ['team_id' => $team->id, 'step' => $step['key'], 'field' => $f['key']],
                ['value' => $value, 'version' => 1, 'first_filled_at' => $at ?? now()],
            );
        }
    }

    private function fillAll(Team $team, ?\DateTimeInterface $at = null): void
    {
        foreach (Deck::template($team->stream)['steps'] as $step) {
            $this->fillStep($team, $step, $at);
        }
    }

    private function bonus(array $data)
    {
        return $this->postJson('/team/bonus', $data);
    }

    /* ---------------------------- Step bonuses ---------------------------- */

    public function test_a_step_bonus_needs_the_step_done_and_a_bonus_phase(): void
    {
        $team = $this->team(4);
        $this->clearDeck($team);
        $this->joinTeam($team);
        $rule = collect(Deck::template($team->stream)['steps'])->firstWhere('key', 'rule');

        $this->goTo('ideas'); // bonus phase, rule unlocked
        $this->bonus(['step' => 'rule', 'text' => 'Our bonus'])->assertStatus(422); // not done yet
        $this->fillStep($team, $rule);
        $this->bonus(['step' => 'line', 'text' => 'x'])->assertStatus(422); // "line" has no bonus
        $this->bonus(['step' => 'rule', 'text' => 'Our bonus'])->assertOk()->assertJsonPath('bonus.steps.rule.text', 'Our bonus');

        $this->goTo('rehearse'); // not a bonus phase
        $this->bonus(['step' => 'rule', 'text' => 'Changed'])->assertStatus(423);
        $this->assertSame('Our bonus', BonusEntry::where('team_id', $team->id)->value('text'));
    }

    public function test_only_adults_tick_bonuses_and_ticks_give_fun_points(): void
    {
        $team = $this->team(4);
        $this->clearDeck($team);
        $this->fillStep($team, collect(Deck::template($team->stream)['steps'])->firstWhere('key', 'rule'));
        $this->goTo('ideas');
        $this->joinTeam($team);
        $this->bonus(['step' => 'rule', 'text' => 'Our bonus'])->assertOk();
        $entry = BonusEntry::where('team_id', $team->id)->firstOrFail();

        // A team device cannot tick; neither can a judge or a guest.
        $this->post("/mentor/bonus/{$entry->id}/tick")->assertRedirect('/login');
        $this->actingAs(User::where('role', 'judge')->first())->post("/mentor/bonus/{$entry->id}/tick")->assertForbidden();
        $this->assertSame(0, Bonus::funPoints($team));

        $this->actingAs(User::where('role', 'mentor')->first())->postJson("/mentor/bonus/{$entry->id}/tick")->assertOk()->assertJsonPath('ticked', true);
        $this->assertSame(config('workspace.bonus_points.step'), Bonus::funPoints($team->fresh()));

        // Once ticked the team cannot change it; unticking takes the points away.
        $this->actingAs(User::where('role', 'organiser')->first())->postJson("/mentor/bonus/{$entry->id}/tick")->assertJsonPath('ticked', false);
        $this->assertSame(0, Bonus::funPoints($team));
    }

    public function test_fun_points_never_touch_judging(): void
    {
        $team = $this->team(4);
        $before = Score::query()->get()->toArray();
        $entry = BonusEntry::create(['team_id' => $team->id, 'step' => 'team', 'text' => 'x']);
        $this->actingAs(User::where('role', 'organiser')->first())->postJson("/mentor/bonus/{$entry->id}/tick")->assertOk();
        $this->assertSame($before, Score::query()->get()->toArray());

        $board = $this->actingAs(User::where('role', 'organiser')->first())->get('/admin/results');
        $this->assertStringNotContainsString('funPoints', (string) $board->getContent());
    }

    /* ---------------------------- Lightning ---------------------------- */

    public function test_lightning_answers_only_while_the_round_runs(): void
    {
        $org = User::where('role', 'organiser')->first();
        $this->actingAs($org)->post('/admin/live/lightning', ['prompt' => 'made up'])->assertSessionHasErrors('prompt');
        $this->actingAs(User::where('role', 'mentor')->first())->post('/admin/live/lightning', ['prompt' => 'emoji'])->assertForbidden();
        $this->actingAs($org)->post('/admin/live/lightning', ['prompt' => 'emoji', 'seconds' => 60])->assertRedirect();
        $round = Bonus::currentLightning(Event::current());
        $this->assertNotNull($round);

        auth()->logout();
        $team = $this->team(4);
        $this->joinTeam($team);
        $this->getJson('/team/state')->assertJsonPath('bonus.lightning.id', $round->id);
        $this->bonus(['lightning_id' => $round->id, 'text' => '🔐👀'])->assertOk()->assertJsonPath('bonus.lightning.answer', '🔐👀');

        $this->travel(61)->seconds();
        $this->bonus(['lightning_id' => $round->id, 'text' => 'Too late'])->assertStatus(423);
        $this->getJson('/team/state')->assertJsonPath('bonus.lightning', null);
        $this->assertSame('🔐👀', BonusEntry::where('lightning_round_id', $round->id)->value('text'));
    }

    public function test_bonus_answers_are_short_and_word_filtered_not_blocked(): void
    {
        $team = $this->team(4);
        $this->joinTeam($team);
        $this->actingAs(User::where('role', 'organiser')->first())->post('/admin/live/lightning', ['prompt' => 'feel']);
        auth()->logout();
        $round = Bonus::currentLightning(Event::current());
        $this->bonus(['lightning_id' => $round->id, 'text' => str_repeat('x', 201)])->assertStatus(422);
        $word = config('workspace.flag_words')[0];
        $this->bonus(['lightning_id' => $round->id, 'text' => "This is $word"])->assertOk();
        $this->assertNotEmpty(BonusEntry::where('lightning_round_id', $round->id)->value('flags'));
    }

    /* ---------------------------- Badges ---------------------------- */

    public function test_on_the_clock_needs_every_step_filled_before_its_phase_ended(): void
    {
        $team = $this->team(4);
        $event = Event::current();
        $this->clearDeck($team);
        PhaseLog::query()->delete();
        $this->fillAll($team, now()->subHour());
        $this->assertNotContains('on_the_clock', Bonus::badges($team, $event)); // phases never ran

        foreach ($event->phases() as $p) {
            PhaseLog::create(['event_id' => $event->id, 'phase_key' => $p['key'], 'started_at' => now()->subMinutes(50), 'ended_at' => now()->subMinutes(30)]);
        }
        $this->assertContains('on_the_clock', Bonus::badges($team, $event));

        DeckAnswer::where('team_id', $team->id)->where('step', 'line')->update(['first_filled_at' => now()]);
        $this->assertNotContains('on_the_clock', Bonus::badges($team, $event)); // one step late
    }

    public function test_the_run_of_show_logs_phase_ends(): void
    {
        $event = Event::current();
        PhaseLog::query()->delete();
        $this->goTo('rate');
        $this->assertNotNull(PhaseLog::where('phase_key', 'welcome')->value('ended_at'));
        $this->assertNull(PhaseLog::where('phase_key', 'rate')->value('ended_at'));
        $this->assertSame($event->id, PhaseLog::first()->event_id);
    }

    public function test_everyones_voice_needs_a_card_from_every_teen(): void
    {
        $team = $this->team(4);
        IdeaCard::where('team_id', $team->id)->delete();
        $teens = $team->teens()->get();
        foreach ($teens->slice(1) as $teen) {
            IdeaCard::create(['team_id' => $team->id, 'registration_id' => $teen->id, 'text' => 'An idea']);
        }
        $this->assertNotContains('everyones_voice', Bonus::badges($team));
        IdeaCard::create(['team_id' => $team->id, 'registration_id' => $teens->first()->id, 'text' => 'Mine too']);
        $this->assertContains('everyones_voice', Bonus::badges($team));
    }

    public function test_plain_words_needs_every_text_box_within_its_limit(): void
    {
        $team = $this->team(4);
        $this->clearDeck($team);
        $this->fillAll($team);
        $this->assertContains('plain_words', Bonus::badges($team));

        $field = collect(Deck::template($team->stream)['steps'])->pluck('fields', 'key')
            ->map(fn ($fields) => collect($fields)->first(fn ($f) => $f['kind'] === 'text' && $f['words']))->filter()->map(fn ($f, $step) => [$step, $f])->first();
        [$step, $f] = $field;
        DeckAnswer::where('team_id', $team->id)->where('step', $step)->where('field', $f['key'])
            ->update(['value' => implode(' ', array_fill(0, $f['words'] + 1, 'word'))]);
        $this->assertNotContains('plain_words', Bonus::badges($team));

        DeckAnswer::where('team_id', $team->id)->where('step', $step)->where('field', $f['key'])->delete();
        $this->assertNotContains('plain_words', Bonus::badges($team));
    }

    public function test_bonus_hunter_needs_every_step_bonus_ticked(): void
    {
        $team = $this->team(4);
        $this->clearDeck($team);
        $withBonus = collect(Deck::template($team->stream)['steps'])->filter(fn ($s) => $s['bonus'])->pluck('key');
        $this->assertNotEmpty($withBonus);
        foreach ($withBonus as $step) {
            BonusEntry::create(['team_id' => $team->id, 'step' => $step, 'text' => 'x', 'ticked_at' => now(), 'points' => 10]);
        }
        $this->assertContains('bonus_hunter', Bonus::badges($team));
        BonusEntry::where('team_id', $team->id)->where('step', $withBonus->last())->update(['ticked_at' => null]);
        $this->assertNotContains('bonus_hunter', Bonus::badges($team));
    }

    public function test_badges_are_only_the_configured_ones(): void
    {
        foreach (Event::current()->teams as $team) {
            $this->assertEmpty(array_diff(Bonus::badges($team), array_keys(config('workspace.badges'))));
        }
    }

    /* ---------------------------- Shared screens ---------------------------- */

    public function test_the_wall_shows_fun_points_with_codes_never_names(): void
    {
        config(['genalpha.wall_token' => 'secret-token']);
        $res = $this->get('/wall/secret-token/data')->assertOk()->assertJsonStructure(['fun' => [['team', 'points', 'badges']]]);
        $this->assertGreaterThan(0, collect($res->json('fun'))->max('points'));
        foreach (Registration::whereNotNull('first_name')->where('first_name', '!=', '')->get() as $r) {
            $this->assertStringNotContainsString($r->first_name, $res->getContent());
        }
    }

    public function test_the_team_view_never_shows_adult_ticks_or_flags_of_others(): void
    {
        $team = $this->team(1);
        $this->joinTeam($team);
        $state = $this->getJson('/team/state')->assertOk()->json();
        $this->assertNull($state['bonusEntries'] ?? null);
        $this->assertArrayHasKey('funPoints', $state['bonus']);
    }

    public function test_the_purge_keeps_bonus_answers_but_not_who_wrote_them(): void
    {
        $team = $this->team(4);
        $this->joinTeam($team);
        $this->actingAs(User::where('role', 'organiser')->first())->post('/admin/live/lightning', ['prompt' => 'title']);
        auth()->logout();
        $this->bonus(['lightning_id' => Bonus::currentLightning(Event::current())->id, 'text' => 'Keep me'])->assertOk();
        $this->artisan('genalpha:purge-personal-data', ['--force' => true])->assertSuccessful();
        $entry = BonusEntry::where('text', 'Keep me')->first();
        $this->assertNotNull($entry);
        $this->assertNull($entry->registration_id);
    }
}
