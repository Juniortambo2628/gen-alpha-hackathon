<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CardVote;
use App\Models\DeclarationLine;
use App\Models\DeclarationVote;
use App\Models\Event;
use App\Models\IdeaCard;
use App\Models\LiveState;
use App\Models\PeoplesChoiceVote;
use App\Models\Rating;
use App\Models\Registration;
use App\Models\Team;
use App\Models\TeamDevice;
use App\Models\User;
use App\Services\Feedback;
use App\Services\RoomVote;
use App\Services\TeamDraw;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** DECISIONS 99: mentors lead the groups. The draw spreads them; their screen answers for each teen by code. */
class MentorLedTest extends TestCase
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

    private function mentorUser(string $name = 'Demo Mentor'): User
    {
        $user = User::where('role', 'mentor')->where('name', $name)->first()
            ?? User::factory()->create(['role' => 'mentor', 'name' => $name]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function organiser(): User
    {
        return User::where('role', 'organiser')->firstOrFail();
    }

    /** Signs the mentor in and opens the team's workspace on this screen. */
    private function openAsMentor(Team $team, ?User $user = null): User
    {
        $user ??= $this->mentorUser();
        $this->actingAs($user)->post("/mentor/teams/{$team->id}/open")->assertRedirect('/team');

        return $user;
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

    public function test_the_draw_spreads_every_active_mentor_login_evenly_and_a_redraw_respreads_them(): void
    {
        foreach (['Mentor Amani', 'Mentor Baraka', 'Mentor Chiku', 'Mentor Dalila'] as $name) {
            $this->mentorUser($name);
        }
        $off = User::factory()->create(['role' => 'mentor', 'name' => 'Mentor Off', 'disabled_at' => now()]);
        $judge = User::where('role', 'judge')->first();

        $result = app(TeamDraw::class)->run(Event::current(), true, 7);
        $teams = Event::current()->teams()->pluck('id');
        $active = User::where('role', 'mentor')->whereNull('disabled_at')->get();

        $this->assertSame($active->count(), $result['mentors']);
        $this->assertTrue($active->every(fn ($u) => $teams->contains($u->team_id)));
        $perTeam = $active->countBy('team_id');
        $this->assertLessThanOrEqual(1, $perTeam->max() - ($perTeam->count() < $teams->count() ? 0 : $perTeam->min()));
        $this->assertNull($off->fresh()->team_id);
        $this->assertNull($judge->fresh()->team_id);

        // From the Teams page: audited, with the count.
        $this->actingAs($this->organiser())->post('/admin/teams/draw', ['include_confirmed' => true])->assertSessionHas('success');
        $this->assertSame($active->count(), AuditLog::where('action', 'team.draw')->latest('id')->first()->meta['mentors']);
        $newTeams = Event::current()->teams()->pluck('id');
        $this->assertTrue(User::where('role', 'mentor')->whereNull('disabled_at')->get()->every(fn ($u) => $newTeams->contains($u->team_id)));
    }

    public function test_the_teams_page_lists_mentors_by_name_and_a_move_is_audited(): void
    {
        $mentor = $this->mentorUser();
        $mentor->forceFill(['team_id' => $this->team(1)->id])->save();
        $to = $this->team(2);
        $org = $this->organiser();

        $this->actingAs($org)->get('/admin/teams')->assertInertia(fn ($p) => $p
            ->where('teams.0.mentors.0.name', 'Demo Mentor'));

        // A screen the mentor opened for the old team stops working there.
        [$device] = TeamDevice::issue($this->team(1), null, $mentor);
        $this->actingAs($org)->post("/admin/teams/mentors/{$mentor->id}", ['team_id' => $to->id])->assertSessionHas('success');
        $this->assertSame($to->id, $mentor->fresh()->team_id);
        $this->assertModelMissing($device);
        $log = AuditLog::where('action', 'team.mentor')->latest('id')->first();
        $this->assertSame($to->number, $log->meta['team']);

        // Off the teams; another event's team or a non-mentor is refused.
        $this->actingAs($org)->post("/admin/teams/mentors/{$mentor->id}", ['team_id' => null])->assertSessionHas('success');
        $this->assertNull($mentor->fresh()->team_id);
        $this->actingAs($org)->post("/admin/teams/mentors/{$mentor->id}", ['team_id' => 999999])->assertSessionHasErrors('team_id');
        $this->actingAs($org)->post('/admin/teams/mentors/'.User::where('role', 'judge')->first()->id, ['team_id' => $to->id])->assertNotFound();

        // Mentors cannot move themselves.
        $this->actingAs($mentor)->post("/admin/teams/mentors/{$mentor->id}", ['team_id' => $to->id])->assertForbidden();
    }

    public function test_a_mentors_screen_shows_mentor_never_a_name_and_answers_for_any_teen_by_code(): void
    {
        $team = $this->team(1);
        $mate = $this->teen($team, 1);
        $this->openAsMentor($team);

        $state = $this->getJson('/team/state')->assertOk()->json();
        $this->assertSame('Mentor', $state['me']);
        $this->assertTrue($state['mentor']);
        $this->assertTrue($state['canAnswerForOthers']); // no group rep needed
        $this->assertStringNotContainsString('Demo Mentor', json_encode($state));

        $this->postJson('/team/cards', ['text' => 'Mentor wrote this down', 'as' => $mate->code])->assertOk();
        $this->assertSame($mate->id, IdeaCard::where('text', 'Mentor wrote this down')->value('registration_id'));
        $this->postJson('/team/cards', ['text' => 'Wrong team code', 'as' => $this->teen($this->team(2))->code])->assertStatus(422);

        // The team's other screens see the lock as "Mentor", never the name.
        $this->postJson('/team/lock', ['field' => 'deck.problem.story'])->assertOk();
        $this->flushSession();
        $this->post('/join', ['join_code' => $team->joinCode()]);
        $this->assertSame('Mentor', $this->getJson('/team/state')->json('locks')['deck.problem.story'] ?? null);
    }

    public function test_a_mentors_screen_stops_working_after_sign_out_switch_off_or_for_someone_else(): void
    {
        $team = $this->team(1);
        $user = $this->openAsMentor($team);
        $this->getJson('/team/state')->assertOk();

        // Switched off: the screen is refused at once.
        $user->forceFill(['disabled_at' => now()])->save();
        $this->getJson('/team/state')->assertStatus(401);
        $user->forceFill(['disabled_at' => null])->save();

        // Switching the login off on the Staff page removes its team screens too.
        TeamDevice::issue($team, null, $user);
        $this->actingAs($this->organiser())->withSession(['auth.password_confirmed_at' => time()])
            ->post("/admin/staff/{$user->id}/disable")->assertSessionHas('success');
        $this->assertSame(0, TeamDevice::where('user_id', $user->id)->count());
        $user->forceFill(['disabled_at' => null])->save();
        $this->flushSession();

        // Signed out: refused, and signing out removes the screen.
        $this->openAsMentor($team, $user);
        auth()->logout();
        $this->getJson('/team/state')->assertStatus(401);
        $this->openAsMentor($team, $user);
        $this->post('/logout');
        $this->assertSame(0, TeamDevice::where('user_id', $user->id)->count());

        // Another login on the same browser session: refused.
        $this->openAsMentor($team, $user);
        $this->actingAs($this->organiser());
        $this->getJson('/team/state')->assertStatus(401);

        // Only mentors (and organisers) can open one.
        $this->actingAs(User::where('role', 'judge')->first())->post("/mentor/teams/{$team->id}/open")->assertForbidden();
    }

    public function test_ratings_from_a_mentors_screen_are_confirmed_by_that_mentor(): void
    {
        $team = $this->team(1);
        $mate = $this->teen($team, 1);
        $user = $this->openAsMentor($team);
        $this->goTo('rate');
        $clause = array_key_first(Event::current()->setting('clauses'));
        $version = Rating::where('team_id', $team->id)->where('clause', $clause)->value('version') ?? 0;

        $this->postJson('/team/ratings', ['clause' => $clause, 'colour' => 'amber', 'reason' => 'Needs work', 'version' => $version, 'as' => $mate->code])->assertOk();
        $rating = Rating::where('team_id', $team->id)->where('clause', $clause)->sole();
        $this->assertNotNull($rating->confirmed_at);
        $this->assertSame($user->id, $rating->confirmed_by);
        $this->assertSame($mate->id, $rating->registration_id);

        // From a teen's phone, a change still needs the adult's review.
        $this->flushSession();
        auth()->logout();
        $this->post("/pass/{$mate->qr_token}/join");
        $this->postJson('/team/ratings', ['clause' => $clause, 'colour' => 'green', 'reason' => 'Fine now', 'version' => $rating->version])->assertOk();
        $this->assertNull($rating->fresh()->confirmed_at);
    }

    public function test_dots_and_feedback_on_a_mentors_screen_need_the_teens_code(): void
    {
        $team = $this->team(1);
        $mate = $this->teen($team, 1);
        $this->openAsMentor($team);
        $card = IdeaCard::create(['team_id' => $team->id, 'text' => 'A card to dot']);

        $this->postJson("/team/cards/{$card->id}/vote")->assertStatus(422);
        $this->assertSame(0, CardVote::where('idea_card_id', $card->id)->count());
        $this->postJson("/team/cards/{$card->id}/vote", ['as' => $mate->code])->assertOk();
        $this->assertSame(['r:'.$mate->id], CardVote::where('idea_card_id', $card->id)->pluck('voter')->all());

        $this->goTo('close');
        $answers = collect(Feedback::form()['questions'])->mapWithKeys(fn ($q) => [$q['key'] => 5])->all();
        $this->postJson('/team/feedback', ['answers' => $answers])->assertStatus(422);
        $this->postJson('/team/feedback', ['answers' => $answers, 'as' => $mate->code])->assertOk();
        $this->assertTrue(Feedback::sent(Event::current(), Feedback::key($mate)));
    }

    public function test_room_votes_on_a_mentors_screen_go_to_the_teen_it_is_handed_to(): void
    {
        $team = $this->team(1);
        $mate = $this->teen($team, 1);
        $other = $this->team(2);
        $line = DeclarationLine::create(['team_id' => $other->id, 'text' => 'Children should be asked first', 'approved' => true, 'approved_at' => now()]);
        $org = $this->organiser();
        $this->actingAs($org)->post('/admin/live/votes', ['vote' => 'declaration', 'state' => 'open']);
        $this->actingAs($org)->post('/admin/live/votes', ['vote' => 'peoples_choice', 'state' => 'open']);
        $this->openAsMentor($team);

        // The ballot is on the mentor's screen, but nothing counts until a teen's code is picked.
        $ballot = $this->getJson('/team/state')->json('roomVote.ballot');
        $this->assertFalse($ballot['canVote']);
        $this->assertTrue(collect($ballot['lines'])->contains('id', $line->id));
        $this->assertArrayNotHasKey('votes', $ballot['lines'][0]); // no counts while open
        $this->postJson("/team/vote/line/{$line->id}")->assertStatus(422);
        $this->postJson('/team/vote/team', ['team_id' => $other->id])->assertStatus(422);
        $this->assertFalse(DeclarationVote::where('voter', RoomVote::voter($mate))->exists());

        $this->postJson("/team/vote/line/{$line->id}", ['as' => $mate->code])->assertOk()->assertJsonPath('roomVote.ballot.canVote', true);
        $this->assertTrue(DeclarationVote::where('declaration_line_id', $line->id)->where('voter', RoomVote::voter($mate))->exists());
        $this->postJson('/team/vote/team', ['team_id' => $other->id, 'as' => $mate->code])->assertOk()->assertJsonPath('roomVote.ballot.myTeamVote', $other->id);
        $this->assertSame($other->id, PeoplesChoiceVote::where('voter', RoomVote::voter($mate))->value('team_id'));

        // Still the teen's own rules: not their own team, and only checked-in teens.
        $this->postJson('/team/vote/team', ['team_id' => $team->id, 'as' => $mate->code])->assertStatus(422);
        $absent = $team->teens()->orderBy('code')->get()[2];
        $absent->forceFill(['status' => 'confirmed'])->save();
        $this->postJson("/team/vote/line/{$line->id}", ['as' => $absent->code])->assertStatus(422);

        // The main screen and teen phones vote on each pass, not here.
        $this->flushSession();
        auth()->logout();
        $this->post('/join', ['join_code' => $team->joinCode()]);
        $this->assertArrayNotHasKey('ballot', $this->getJson('/team/state')->json('roomVote'));
        $this->postJson("/team/vote/line/{$line->id}", ['as' => $mate->code])->assertForbidden();
    }
}
