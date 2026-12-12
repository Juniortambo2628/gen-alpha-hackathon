<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CardVote;
use App\Models\DeckAnswer;
use App\Models\Event;
use App\Models\IdeaCard;
use App\Models\LiveState;
use App\Models\PeoplesChoiceVote;
use App\Models\Rating;
use App\Models\Registration;
use App\Models\Team;
use App\Models\User;
use App\Services\Feedback;
use App\Services\RoomVote;
use App\Services\RunOfShow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** DECISIONS 97: the group rep answers for teammates without a device; screens are told where the phase is. */
class GroupRepTest extends TestCase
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

    private function teen(Team $team, int $nth = 0): Registration
    {
        $teen = $team->teens()->orderBy('code')->get()[$nth];
        $teen->forceFill(['status' => 'checked_in', 'checked_in_at' => now()])->issuePass();
        $teen->save();

        return $teen;
    }

    private function mentor()
    {
        $user = User::where('role', 'mentor')->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->actingAs($user);
    }

    private function makeRep(Team $team, Registration $teen): void
    {
        $this->mentor()->post("/mentor/teams/{$team->id}/rep", ['code' => $teen->code])->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function goTo(string $key): void
    {
        $event = Event::current();
        $live = LiveState::for($event);
        $n = count($event->phases());
        $live->apply('start', $n);
        $target = collect($event->phases())->search(fn ($p) => $p['key'] === $key);
        for ($k = 0; $k < $target; $k++) {
            $live->apply('next', $n);
        }
    }

    public function test_the_mentor_picks_and_clears_the_rep_by_code_and_it_is_audited(): void
    {
        $team = $this->team(1);
        $teen = $this->teen($team);

        $this->mentor()->post("/mentor/teams/{$team->id}/rep", ['code' => $this->teen($this->team(2))->code])->assertSessionHasErrors('code');
        $this->assertNull($team->fresh()->rep_registration_id);

        $this->mentor()->post("/mentor/teams/{$team->id}/rep", ['code' => strtolower($teen->code)])->assertSessionHasNoErrors();
        $this->assertSame($teen->id, $team->fresh()->rep_registration_id);
        $this->mentor()->get("/mentor/teams/{$team->id}/workspace")->assertJsonFragment(['code' => $teen->code, 'rep' => true]);
        $log = AuditLog::where('action', 'team.rep')->latest('id')->first();
        $this->assertSame(['rep' => $teen->code], $log->meta);

        $this->mentor()->post("/mentor/teams/{$team->id}/rep", ['code' => ''])->assertSessionHasNoErrors();
        $this->assertNull($team->fresh()->rep_registration_id);

        // Teens and screens cannot pick a rep.
        auth()->logout();
        $this->post("/mentor/teams/{$team->id}/rep", ['code' => $teen->code])->assertRedirect('/login');
    }

    public function test_without_a_rep_nobody_answers_for_someone_else(): void
    {
        $team = $this->team(1);
        $mate = $this->teen($team, 1);
        $this->post('/join', ['join_code' => $team->joinCode()]);

        $this->postJson('/team/cards', ['text' => 'Ask before posting', 'as' => $mate->code])->assertForbidden();
        $this->getJson('/team/state?as='.$mate->code)->assertForbidden();
        $this->assertSame(0, IdeaCard::where('text', 'Ask before posting')->count());
    }

    public function test_the_reps_phone_answers_for_a_teammate_and_it_counts_as_theirs(): void
    {
        $team = $this->team(1);
        $rep = $this->teen($team);
        $mate = $this->teen($team, 1);
        $this->makeRep($team, $rep);
        $this->post("/pass/{$rep->qr_token}/join");

        $state = $this->postJson('/team/cards', ['text' => 'Apps should ask our age kindly', 'as' => $mate->code])->assertOk()->json();
        $card = IdeaCard::where('text', 'Apps should ask our age kindly')->sole();
        $this->assertSame($mate->id, $card->registration_id);
        $this->assertSame($mate->code, $state['answeringFor']);
        $this->assertTrue($state['canAnswerForOthers']);
        $this->assertTrue(collect($state['members'])->firstWhere('code', $mate->code)['contributed']);

        // Dots: the teammate's own three, apart from the rep's.
        $this->postJson("/team/cards/{$card->id}/vote", ['as' => $mate->code])->assertOk();
        $this->postJson("/team/cards/{$card->id}/vote")->assertOk();
        $this->assertEqualsCanonicalizing(['r:'.$mate->id, 'r:'.$rep->id], CardVote::where('idea_card_id', $card->id)->pluck('voter')->all());
        $own = fn ($json) => collect($json['cards'])->firstWhere('id', $card->id)['own'];
        $mates = $this->getJson('/team/state?as='.$mate->code)->json();
        $this->assertSame(max(0, 3 - CardVote::where('voter', 'r:'.$mate->id)->count()), $mates['votesLeft']);
        $this->assertTrue($own($mates));
        $this->assertFalse($own($this->getJson('/team/state')->json()));

        // Ratings and deck answers are credited to the teammate too.
        $this->goTo('rate');
        $clause = array_key_first(Event::current()->setting('clauses'));
        $version = Rating::where('team_id', $team->id)->where('clause', $clause)->value('version') ?? 0;
        $this->postJson('/team/ratings', ['clause' => $clause, 'colour' => 'green', 'reason' => 'Fair', 'version' => $version, 'as' => $mate->code])->assertOk();
        $this->assertSame($mate->id, Rating::where('team_id', $team->id)->where('clause', $clause)->sole()->registration_id);
        $this->goTo('problem');
        $version = DeckAnswer::where('team_id', $team->id)->where('step', 'problem')->where('field', 'story')->value('version') ?? 0;
        $this->postJson('/team/deck', ['step' => 'problem', 'field' => 'story', 'value' => 'A stranger messaged a friend', 'version' => $version, 'as' => $mate->code])->assertOk();
        $this->assertSame($mate->id, DeckAnswer::where('team_id', $team->id)->where('step', 'problem')->where('field', 'story')->sole()->registration_id);

        // Feedback is the teammate's one response, not the rep's.
        $this->goTo('close');
        $this->assertFalse(Feedback::sent(Event::current(), Feedback::key($mate)));
        $answers = collect(Feedback::form()['questions'])->mapWithKeys(fn ($q) => [$q['key'] => 4])->all();
        $this->postJson('/team/feedback', ['answers' => $answers, 'as' => $mate->code])->assertOk();
        $this->assertTrue(Feedback::sent(Event::current(), Feedback::key($mate)));
        $this->assertFalse(Feedback::sent(Event::current(), Feedback::key($rep)));
    }

    public function test_only_the_rep_or_the_main_screen_and_only_for_teammates(): void
    {
        $team = $this->team(1);
        $rep = $this->teen($team);
        $mate = $this->teen($team, 1);
        $other = $this->teen($team, 2);
        $stranger = $this->teen($this->team(2));
        $this->makeRep($team, $rep);

        // Another teen's phone on the same team: refused.
        $this->post("/pass/{$other->qr_token}/join");
        $this->postJson('/team/cards', ['text' => 'Not my card to add', 'as' => $mate->code])->assertForbidden();
        $this->flushSession();

        // The rep's phone, for someone on another team: refused.
        $this->post("/pass/{$rep->qr_token}/join");
        $this->postJson('/team/cards', ['text' => 'Wrong team entirely', 'as' => $stranger->code])->assertStatus(422);
        $this->flushSession();

        // The team's main screen, once there is a rep: allowed.
        $this->post('/join', ['join_code' => $team->joinCode()]);
        $this->postJson('/team/cards', ['text' => 'From the main screen', 'as' => $mate->code])->assertOk()
            ->assertJsonPath('answeringFor', $mate->code);
        $this->assertSame($mate->id, IdeaCard::where('text', 'From the main screen')->value('registration_id'));

        // A rep moved to another team is no longer this team's rep.
        Registration::whereKey($rep->id)->update(['team_id' => $this->team(2)->id]);
        $this->postJson('/team/cards', ['text' => 'Rep has moved team', 'as' => $mate->code])->assertForbidden();
        Registration::whereKey($rep->id)->update(['team_id' => $team->id]);

        // Clearing the rep takes the power away at once.
        $team->fresh()->forceFill(['rep_registration_id' => null])->save();
        $this->postJson('/team/cards', ['text' => 'After the rep is cleared', 'as' => $mate->code])->assertForbidden();
    }

    public function test_the_rep_casts_room_votes_for_a_teammate_and_nobody_else_can(): void
    {
        $team = $this->team(1);
        $rep = $this->teen($team);
        $mate = $this->teen($team, 1);
        $other = $this->teen($team, 2);
        $this->makeRep($team, $rep);
        $this->actingAs(User::where('role', 'organiser')->first())->post('/admin/live/votes', ['vote' => 'peoples_choice', 'state' => 'open']);
        auth()->logout();
        $pick = $this->team(2);

        $this->get("/pass/{$rep->qr_token}/vote?for={$mate->code}")->assertOk()
            ->assertInertia(fn ($p) => $p->where('code', $rep->code)->where('forCode', $mate->code)->where('teammates', fn ($c) => collect($c)->contains($mate->code) && ! collect($c)->contains($rep->code)));
        $this->post("/pass/{$rep->qr_token}/vote/team", ['team_id' => $pick->id, 'for' => $mate->code])->assertSessionHasNoErrors();
        $this->assertSame($pick->id, PeoplesChoiceVote::where('voter', RoomVote::voter($mate))->value('team_id'));
        $this->assertNull(PeoplesChoiceVote::where('voter', RoomVote::voter($rep))->value('team_id'));

        // A teen who is not the rep cannot vote for anyone else; nor can the rep for another team's teen.
        $this->post("/pass/{$other->qr_token}/vote/team", ['team_id' => $pick->id, 'for' => $mate->code])->assertForbidden();
        $this->get("/pass/{$other->qr_token}/vote")->assertInertia(fn ($p) => $p->where('teammates', []));
        $this->post("/pass/{$rep->qr_token}/vote/team", ['team_id' => $pick->id, 'for' => $this->teen($pick)->code])->assertNotFound();
    }

    public function test_every_phase_names_the_section_screens_take_people_to(): void
    {
        $event = Event::current();
        $expect = [
            'welcome' => ['ideas', null], 'rate' => ['rate', null], 'problem' => ['deck', 'team'], 'rule' => ['deck', 'rule'],
            'build' => ['deck', 'build'], 'voice' => ['deck', 'voice'], 'line' => ['deck', 'line'],
            'shortlist' => ['deck', null], 'pitches' => ['deck', null], 'close' => ['vote', null],
        ];
        foreach ($expect as $key => [$section, $step]) {
            LiveState::for($event)->delete();
            $this->goTo($key);
            $phase = RunOfShow::state($event)['phase'];
            $this->assertSame($key, $phase['key']);
            $this->assertSame(['section' => $section, 'step' => $step], $phase['focus'], $key);
        }
        $this->getJson('/live/state')->assertJsonPath('phase.focus.section', 'vote');
    }

    public function test_the_pass_highlights_the_room_vote_while_it_is_open(): void
    {
        $teen = $this->teen($this->team(1));
        $this->get("/pass/{$teen->qr_token}")->assertInertia(fn ($p) => $p->where('voteOpen', false));
        $this->actingAs(User::where('role', 'organiser')->first())->post('/admin/live/votes', ['vote' => 'declaration', 'state' => 'open']);
        auth()->logout();
        $this->get("/pass/{$teen->qr_token}")->assertInertia(fn ($p) => $p->where('voteOpen', true));
    }
}
