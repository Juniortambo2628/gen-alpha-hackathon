<?php

namespace Tests\Feature;

use App\Models\CardVote;
use App\Models\Event;
use App\Models\IdeaCard;
use App\Models\LiveState;
use App\Models\Rating;
use App\Models\Registration;
use App\Models\Team;
use App\Models\TeamDevice;
use App\Models\TeamNudge;
use App\Models\User;
use App\Support\WordFilter;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceTest extends TestCase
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

    /** A checked-in teen on the team, with a pass. */
    private function teen(Team $team, int $nth = 0): Registration
    {
        $teen = $team->teens()->orderBy('code')->get()[$nth];
        $teen->forceFill(['status' => 'checked_in', 'checked_in_at' => now()])->issuePass();
        $teen->save();

        return $teen;
    }

    private function joinWithPass(Registration $teen)
    {
        return $this->post("/pass/{$teen->qr_token}/join");
    }

    private function openRating(): void
    {
        $event = Event::current();
        $live = LiveState::for($event);
        $live->apply('start', count($event->phases()));
        $live->apply('next', count($event->phases())); // phase 2 unlocks "rate"
    }

    public function test_a_teen_joins_their_own_team_with_their_pass(): void
    {
        $team = $this->team(2);
        $teen = $this->teen($team);
        $this->joinWithPass($teen)->assertRedirect('/team');

        $this->get('/team')->assertOk()->assertInertia(fn ($p) => $p->component('Team/Workspace')
            ->where('initial.team.number', 2)->where('initial.me', $teen->code));
        $this->assertSame(1, TeamDevice::where('registration_id', $teen->id)->count());
    }

    public function test_a_pass_from_team_2_cannot_join_team_3(): void
    {
        $teen = $this->teen($this->team(2));
        $other = $this->team(3);

        $this->post('/join', ['join_code' => $other->joinCode(), 'pass' => $teen->qr_token])->assertSessionHasErrors('join_code');
        $this->assertSame(0, TeamDevice::count());
        $this->get('/team')->assertRedirect('/join');
        $this->getJson('/team/state')->assertStatus(401);
    }

    public function test_passes_that_are_not_checked_in_or_not_teens_cannot_join(): void
    {
        $team = $this->team(1);
        $teen = $team->teens()->first();
        $teen->forceFill(['status' => 'confirmed'])->issuePass();
        $teen->save();
        $this->joinWithPass($teen)->assertSessionHasErrors('join_code');

        $adult = $team->adults()->first();
        $adult->forceFill(['status' => 'checked_in'])->issuePass();
        $adult->save();
        $this->joinWithPass($adult)->assertSessionHasErrors('join_code');
        $this->post('/pass/not-a-real-token/join')->assertSessionHasErrors('join_code');
        $this->assertSame(0, TeamDevice::count());
    }

    public function test_the_main_screen_joins_with_the_team_code(): void
    {
        $team = $this->team(4);
        $this->post('/join', ['join_code' => strtolower($team->joinCode())])->assertRedirect('/team');
        $this->getJson('/team/state')->assertOk()->assertJsonPath('team.number', 4)->assertJsonPath('me', 'Main screen');

        $this->post('/join', ['join_code' => 'ZZZZZZ'])->assertSessionHasErrors('join_code');
    }

    public function test_nobody_outside_the_team_can_see_or_touch_its_cards(): void
    {
        $team2 = $this->team(2);
        $team3 = $this->team(3);
        $card3 = IdeaCard::create(['team_id' => $team3->id, 'text' => 'Team three secret idea']);

        $this->joinWithPass($this->teen($team2));
        $state = $this->getJson('/team/state')->assertOk()->json();
        $this->assertNotContains('Team three secret idea', array_column($state['cards'], 'text'));
        $this->postJson("/team/cards/{$card3->id}/vote")->assertNotFound();
        $this->deleteJson("/team/cards/{$card3->id}")->assertNotFound();
        $this->assertDatabaseHas('idea_cards', ['id' => $card3->id]);
    }

    public function test_a_device_stops_working_when_its_teen_is_withdrawn_or_moved(): void
    {
        $team = $this->team(1);
        $teen = $this->teen($team);
        $this->joinWithPass($teen);
        $this->getJson('/team/state')->assertOk();

        $teen->update(['team_id' => $this->team(2)->id]);
        $this->getJson('/team/state')->assertStatus(401);
        $this->assertSame(0, TeamDevice::count());
    }

    public function test_cards_show_codes_never_names_and_every_member_sees_them(): void
    {
        $team = $this->team(1);
        $a = $this->teen($team, 0);
        $b = $this->teen($team, 1);

        $this->joinWithPass($a);
        $this->postJson('/team/cards', ['text' => 'Make the report button big'])->assertOk();
        $this->postJson('/team/cards', ['text' => str_repeat('x', 141)])->assertStatus(422);

        $this->joinWithPass($b); // same browser, a second teen (as on a shared phone)
        $res = $this->getJson('/team/state')->assertOk();
        $card = collect($res->json('cards'))->firstWhere('text', 'Make the report button big');
        $this->assertSame($a->code, $card['author']);
        $this->assertFalse($card['own']);
        $this->assertStringNotContainsString($a->first_name, $res->getContent());
        $this->assertTrue(collect($res->json('members'))->firstWhere('code', $a->code)['contributed']);

        // Mentors and organisers see the board without author codes.
        $mentor = User::where('role', 'mentor')->first();
        $mirror = $this->actingAs($mentor)->getJson("/mentor/teams/{$team->id}/workspace")->assertOk();
        $this->assertArrayNotHasKey('author', collect($mirror->json('cards'))->firstWhere('text', 'Make the report button big'));
    }

    public function test_each_member_has_three_dot_votes(): void
    {
        $team = $this->team(1);
        $teen = $this->teen($team);
        CardVote::where('voter', 'r:'.$teen->id)->delete(); // the demo seeder's sample dots
        $cards = collect(range(1, 4))->map(fn ($i) => IdeaCard::create(['team_id' => $team->id, 'text' => "Idea $i"]));
        $this->joinWithPass($teen);

        foreach ($cards->take(3) as $c) {
            $this->postJson("/team/cards/{$c->id}/vote")->assertOk();
        }
        $this->postJson("/team/cards/{$cards[3]->id}/vote")->assertStatus(422);
        $this->assertSame(0, $this->getJson('/team/state')->json('votesLeft'));

        // Tapping a dot again takes it back, so it can move.
        $this->postJson("/team/cards/{$cards[0]->id}/vote")->assertOk();
        $this->postJson("/team/cards/{$cards[3]->id}/vote")->assertOk();
        $this->assertSame(3, CardVote::where('voter', 'r:'.$teen->id)->count());

        // The most-voted card comes first.
        $first = $this->getJson('/team/state')->json('cards.0');
        $this->assertGreaterThanOrEqual(1, $first['votes']);
    }

    public function test_teens_can_remove_only_their_own_cards_and_the_main_screen_can_tidy(): void
    {
        $team = $this->team(1);
        $a = $this->teen($team, 0);
        $b = $this->teen($team, 1);
        $byB = IdeaCard::create(['team_id' => $team->id, 'registration_id' => $b->id, 'text' => 'B idea']);

        $this->joinWithPass($a);
        $this->deleteJson("/team/cards/{$byB->id}")->assertForbidden();

        $this->post('/join', ['join_code' => $team->joinCode()]);
        $this->deleteJson("/team/cards/{$byB->id}")->assertOk();
        $this->assertDatabaseMissing('idea_cards', ['id' => $byB->id]);
    }

    public function test_ratings_open_with_the_run_of_show_and_protect_teams_only(): void
    {
        $protect = $this->team(1);
        $this->joinWithPass($this->teen($protect));
        $body = ['clause' => 'c10', 'colour' => 'red', 'reason' => 'Too vague', 'version' => 0];
        Rating::where('team_id', $protect->id)->delete();

        $this->postJson('/team/ratings', $body)->assertStatus(423);
        $this->openRating();
        $this->postJson('/team/ratings', $body)->assertOk()->assertJsonPath('ratings.0.colour', 'red');

        // Every team on the one challenge rates; only a team on the old Participate stream does not.
        $this->team(2)->update(['stream' => 'participate']);
        $this->joinWithPass($this->teen($this->team(2)));
        $this->postJson('/team/ratings', $body)->assertNotFound();
    }

    public function test_two_devices_editing_the_same_rating_get_a_conflict_not_a_silent_overwrite(): void
    {
        $team = $this->team(1);
        Rating::where('team_id', $team->id)->delete();
        $this->openRating();
        $a = $this->teen($team, 0);
        $b = $this->teen($team, 1);

        $this->joinWithPass($a);
        $this->postJson('/team/ratings', ['clause' => 'c12', 'colour' => 'amber', 'reason' => 'From A', 'version' => 0])->assertOk();

        $this->joinWithPass($b); // B still has version 0 on screen
        $res = $this->postJson('/team/ratings', ['clause' => 'c12', 'colour' => 'green', 'reason' => 'From B', 'version' => 0])->assertStatus(409);
        $this->assertSame('From A', $res->json('conflict.reason'));
        $this->assertSame(1, $res->json('conflict.version'));
        $this->assertSame('From A', Rating::where('team_id', $team->id)->where('clause', 'c12')->value('reason'));

        // B picks theirs explicitly, against the version they were shown.
        $this->postJson('/team/ratings', ['clause' => 'c12', 'colour' => 'green', 'reason' => 'From B', 'version' => 1])->assertOk();
        $rating = Rating::where('team_id', $team->id)->where('clause', 'c12')->first();
        $this->assertSame('From B', $rating->reason);
        $this->assertSame(2, $rating->version);
        $this->assertSame($b->id, $rating->registration_id);
    }

    public function test_typing_locks_show_the_code_to_others_and_expire(): void
    {
        $team = $this->team(1);
        $a = $this->teen($team, 0);
        $this->joinWithPass($a);
        $this->postJson('/team/lock', ['field' => 'rating.c10'])->assertOk();
        $this->assertSame([], $this->getJson('/team/state')->json('locks'), 'You do not see your own lock.');

        $this->post('/join', ['join_code' => $team->joinCode()]);
        $this->assertSame($a->code, $this->getJson('/team/state')->json('locks')['rating.c10']);

        $this->travel(11)->seconds();
        $this->assertSame([], $this->getJson('/team/state')->json('locks'));
    }

    public function test_mentors_confirm_ratings_and_send_only_fixed_nudges(): void
    {
        $team = $this->team(1);
        $mentor = User::where('role', 'mentor')->first();
        $rating = Rating::where('team_id', $team->id)->first();

        $this->actingAs($mentor)->post("/mentor/ratings/{$rating->id}/confirm")->assertRedirect();
        $this->assertNotNull($rating->fresh()->confirmed_at);
        // "What needs you now" confirms in the background (ROADMAP-V5 A7).
        $rating->update(['confirmed_at' => null]);
        $this->actingAs($mentor)->postJson("/mentor/ratings/{$rating->id}/confirm")->assertOk()->assertExactJson(['confirmed' => true]);
        $this->assertNotNull($rating->fresh()->confirmed_at);

        $this->actingAs($mentor)->post('/mentor/nudge', ['team_id' => $team->id, 'nudge' => 'hint'])->assertSessionHasNoErrors();
        $this->actingAs($mentor)->post('/mentor/nudge', ['team_id' => $team->id, 'nudge' => 'Hi, call me on 0712345678'])->assertSessionHasErrors('nudge');
        $this->assertSame(1, TeamNudge::count());

        auth()->logout();
        $this->joinWithPass($this->teen($team));
        $this->getJson('/team/state')->assertJsonPath('nudge.text', config('workspace.nudges.hint'));

        $this->travel(3)->minutes();
        $this->getJson('/team/state')->assertJsonPath('nudge', null);
    }

    public function test_workspace_views_need_the_right_role(): void
    {
        $team = $this->team(1);
        $this->get("/admin/teams/{$team->id}/workspace")->assertRedirect('/login');
        $this->actingAs(User::where('role', 'judge')->first())->getJson("/mentor/teams/{$team->id}/workspace")->assertForbidden();
        $this->actingAs(User::where('role', 'mentor')->first())->get("/admin/teams/{$team->id}/workspace")->assertForbidden();
        $this->actingAs(User::where('role', 'organiser')->first())->get("/admin/teams/{$team->id}/workspace")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/TeamWorkspace')->where('joinCode', $team->fresh()->join_code));
        $this->get('/admin/teams')->assertInertia(fn ($p) => $p->has('teams.0.progress.percent')->has('teams.0.joinCode'));
    }

    public function test_organisers_can_sign_out_every_screen_and_the_code_changes(): void
    {
        $team = $this->team(1);
        $old = $team->joinCode();
        $this->post('/join', ['join_code' => $old]);
        $this->actingAs(User::where('role', 'organiser')->first())->post("/admin/teams/{$team->id}/devices/reset")->assertRedirect();
        $this->assertSame(0, $team->devices()->count());
        $this->assertNotSame($old, $team->fresh()->joinCode());
        $this->post('/join', ['join_code' => $old])->assertSessionHasErrors('join_code');
    }

    public function test_a_whole_room_on_one_wifi_address_is_not_rate_limited(): void
    {
        $team = $this->team(1);
        // 30 screens behind the same IP each join and poll: limits are per browser session, not per IP.
        foreach (range(1, 30) as $i) {
            $this->flushSession();
            $this->post('/join', ['join_code' => $team->joinCode()])->assertRedirect('/team');
            $this->getJson('/team/state')->assertOk();
        }
        $this->assertSame(30, $team->devices()->count());
    }

    public function test_the_word_filter_flags_but_never_blocks(): void
    {
        $this->assertContains('phone', WordFilter::flags('call 0712 345 678'));
        $this->assertContains('email', WordFilter::flags('mail me at a@b.com'));
        $this->assertContains('handle', WordFilter::flags('follow @teenboss'));
        $this->assertContains('word', WordFilter::flags('this rule is stupid'));
        $this->assertContains('name', WordFilter::flags('Our idea came from Wanjiru in class'));
        $this->assertSame([], WordFilter::flags('Age checks in Kenya should not keep our ID. AI must explain itself.'));
        $this->assertSame([], WordFilter::flags('At the Toto Tech Fest Hackathon we said Kenya needs safer apps.'));

        $team = $this->team(1);
        $this->joinWithPass($this->teen($team));
        $this->postJson('/team/cards', ['text' => 'Text Brian on 0712345678'])->assertOk();
        $card = IdeaCard::where('text', 'Text Brian on 0712345678')->first();
        $this->assertEqualsCanonicalizing(['phone', 'name'], $card->flags);

        // Organisers see the flags; the team doesn't.
        $this->assertArrayNotHasKey('flags', collect($this->getJson('/team/state')->json('cards'))->firstWhere('id', $card->id));
        $org = $this->actingAs(User::where('role', 'organiser')->first())->getJson("/admin/teams/{$team->id}/workspace/state");
        $this->assertSame($card->flags, collect($org->json('cards'))->firstWhere('id', $card->id)['flags']);
    }

    public function test_the_purge_keeps_team_outputs_but_unlinks_teens(): void
    {
        $team = $this->team(1);
        $teen = $this->teen($team);
        $this->joinWithPass($teen);
        $this->postJson('/team/cards', ['text' => 'Keep this idea'])->assertOk();
        $card = IdeaCard::where('text', 'Keep this idea')->first();
        $this->postJson("/team/cards/{$card->id}/vote")->assertOk();

        $this->artisan('genalpha:purge-personal-data', ['--force' => true])->assertSuccessful();

        $this->assertSame(0, TeamDevice::count());
        $this->assertNull($card->fresh()->registration_id);
        $this->assertSame('Keep this idea', $card->fresh()->text);
        $this->assertSame(0, CardVote::where('voter', 'like', 'r:%')->count());
        $this->assertSame(0, Rating::whereNotNull('registration_id')->count());
    }
}
