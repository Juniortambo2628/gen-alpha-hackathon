<?php

namespace Tests\Feature;

use App\Models\DeclarationLine;
use App\Models\DeclarationVote;
use App\Models\Event;
use App\Models\LiveState;
use App\Models\PeoplesChoiceVote;
use App\Models\Registration;
use App\Models\Remix;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Services\Bonus;
use App\Services\RoomVote;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoomVoteTest extends TestCase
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
        $teen->forceFill(['status' => 'checked_in'])->issuePass();
        $teen->save();

        return $teen;
    }

    private function open(string $vote, string $state = 'open'): void
    {
        $this->actingAs(User::where('role', 'organiser')->first())->post('/admin/live/votes', compact('vote', 'state'))->assertRedirect();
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

    private function lines()
    {
        return DeclarationLine::where('approved', true)->orderBy('id')->get();
    }

    /* ---------------------------- Declaration ---------------------------- */

    public function test_a_teams_deck_line_goes_to_the_organiser_for_approval(): void
    {
        $team = $this->team(4);
        $this->goTo('impact'); // unlocks "line"
        $teen = $this->teen($team);
        $this->post("/pass/{$teen->qr_token}/join");
        $this->postJson('/team/deck', ['step' => 'line', 'field' => 'line', 'value' => 'We ask to be heard first.', 'version' => 0])->assertOk();
        $line = DeclarationLine::where('team_id', $team->id)->where('source', 'deck')->firstOrFail();
        $this->assertFalse($line->approved);
        $this->assertSame('We ask to be heard first.', $line->text);

        // Approved, voted on, then changed: it needs approving again and the old votes go.
        $line->update(['approved' => true, 'approved_at' => now()]);
        DeclarationVote::create(['declaration_line_id' => $line->id, 'voter' => 'r:999']);
        $this->postJson('/team/deck', ['step' => 'line', 'field' => 'line', 'value' => 'We ask to be heard.', 'version' => 1])->assertOk();
        $line->refresh();
        $this->assertFalse($line->approved);
        $this->assertSame(0, $line->votes()->count());
        $this->assertSame(1, DeclarationLine::where('team_id', $team->id)->where('source', 'deck')->count());
    }

    public function test_each_checked_in_pass_gets_three_dots_one_per_line(): void
    {
        $teen = $this->teen($this->team(1));
        $lines = $this->lines();
        $this->assertGreaterThanOrEqual(4, $lines->count());
        $vote = fn ($line) => $this->post("/pass/{$teen->qr_token}/vote/line/{$line->id}");

        $vote($lines[0])->assertSessionHasErrors('vote'); // not open yet
        $this->open('declaration');
        foreach ($lines->take(3) as $l) {
            $vote($l)->assertSessionHasNoErrors();
        }
        $vote($lines[3])->assertSessionHasErrors('vote'); // a fourth dot
        $this->assertSame(3, DeclarationVote::where('voter', 'r:'.$teen->id)->count());

        // Tapping your own dot takes it back, so a line never gets two from one pass.
        $vote($lines[0])->assertSessionHasNoErrors();
        $this->assertSame(0, DeclarationVote::where('declaration_line_id', $lines[0]->id)->count());
        $vote($lines[3])->assertSessionHasNoErrors();

        // A second phone with the same pass shares the same three dots.
        $this->flushSession();
        $this->post("/pass/{$teen->qr_token}/vote/line/{$lines[0]->id}")->assertSessionHasErrors('vote');

        $this->open('declaration', 'closed');
        $vote($lines[1])->assertSessionHasErrors('vote');
    }

    public function test_only_checked_in_teens_vote_and_only_on_approved_lines(): void
    {
        $this->open('declaration');
        $this->open('peoples_choice');
        $line = $this->lines()->first();
        $teen = $this->team(1)->teens()->orderBy('code')->first();
        $teen->forceFill(['status' => 'confirmed'])->issuePass();
        $teen->save();
        $this->get("/pass/{$teen->qr_token}/vote")->assertNotFound();
        $this->post("/pass/{$teen->qr_token}/vote/line/{$line->id}")->assertNotFound();

        $adult = Registration::where('role', 'mentor')->first();
        $adult->forceFill(['status' => 'checked_in'])->issuePass();
        $adult->save();
        $this->post("/pass/{$adult->qr_token}/vote/line/{$line->id}")->assertNotFound();
        $this->post('/pass/not-a-token/vote/line/'.$line->id)->assertNotFound();

        $ok = $this->teen($this->team(2));
        $hidden = DeclarationLine::create(['team_id' => $this->team(3)->id, 'text' => 'Waiting for approval', 'approved' => false]);
        $this->post("/pass/{$ok->qr_token}/vote/line/{$hidden->id}")->assertNotFound();
        $this->get("/pass/{$ok->qr_token}")->assertInertia(fn ($p) => $p->where('voteUrl', route('pass.vote', $ok->qr_token)));
        $this->get("/pass/{$ok->qr_token}/vote")->assertOk()->assertInertia(fn ($p) => $p->component('Public/Vote')->has('lines', $this->lines()->count()));
        $this->assertSame(0, DeclarationVote::count());
    }

    public function test_the_wall_ranks_lines_by_dots_with_codes_never_names(): void
    {
        config(['genalpha.wall_token' => 'secret-token']);
        $this->getJson('/wall/secret-token/data')->assertJsonPath('votes.lines', []);
        $this->open('declaration');
        $lines = $this->lines();
        foreach ([$this->teen($this->team(1)), $this->teen($this->team(2))] as $teen) {
            $this->post("/pass/{$teen->qr_token}/vote/line/{$lines[2]->id}");
        }
        $res = $this->getJson('/wall/secret-token/data')->assertOk()
            ->assertJsonPath('votes.lines.0.id', $lines[2]->id)
            ->assertJsonPath('votes.lines.0.votes', 2)
            ->assertJsonPath('votes.voters', 2);
        foreach (Registration::whereNotNull('first_name')->where('first_name', '!=', '')->get() as $r) {
            $this->assertStringNotContainsString($r->first_name, $res->getContent());
            $this->assertStringNotContainsString($r->code, $res->getContent());
        }
    }

    public function test_the_declaration_pdf_is_one_page_for_organisers_only(): void
    {
        $this->get('/admin/declaration.pdf')->assertRedirect('/login');
        $this->actingAs(User::where('role', 'judge')->first())->get('/admin/declaration.pdf')->assertForbidden();
        $pdf = $this->actingAs(User::where('role', 'organiser')->first())->get('/admin/declaration.pdf')->assertOk();
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf->getContent()));

        // The top lines are the most-voted.
        $this->open('declaration');
        $line = $this->lines()->last();
        $this->post("/pass/{$this->teen($this->team(1))->qr_token}/vote/line/{$line->id}");
        $this->assertSame($line->text, RoomVote::declaration(Event::current())[0]['text']);
        $this->assertCount(1, RoomVote::declaration(Event::current()));
    }

    /* ---------------------------- People's Choice ---------------------------- */

    public function test_peoples_choice_is_one_vote_for_another_team(): void
    {
        $own = $this->team(1);
        $teen = $this->teen($own);
        $vote = fn (Team $t) => $this->post("/pass/{$teen->qr_token}/vote/team", ['team_id' => $t->id]);

        $vote($this->team(2))->assertSessionHasErrors('team'); // not open
        $this->open('peoples_choice');
        $vote($own)->assertSessionHasErrors('team');
        $vote($this->team(2))->assertSessionHasNoErrors();
        $vote($this->team(3))->assertSessionHasNoErrors(); // changes the vote
        $this->assertSame(1, PeoplesChoiceVote::count());
        $this->assertSame($this->team(3)->id, PeoplesChoiceVote::value('team_id'));
    }

    public function test_peoples_choice_is_its_own_award_shown_once_closed(): void
    {
        config(['genalpha.wall_token' => 'secret-token']);
        $scores = Score::query()->get()->toArray();
        $this->open('peoples_choice');
        foreach ([[1, 0], [1, 1], [2, 0]] as [$team, $nth]) {
            $teen = $this->teen($this->team($team), $nth);
            $this->post("/pass/{$teen->qr_token}/vote/team", ['team_id' => $this->team(5)->id]);
        }
        $this->getJson('/wall/secret-token/data')->assertJsonPath('votes.winners', [])->assertJsonPath('votes.peoplesVoters', 3);
        $this->open('peoples_choice', 'closed');
        $this->getJson('/wall/secret-token/data')->assertJsonPath('votes.winners', [$this->team(5)->label()]);
        $this->assertSame($scores, Score::query()->get()->toArray());
        $this->actingAs(User::where('role', 'organiser')->first())->get('/admin/live')
            ->assertInertia(fn ($p) => $p->where('votes.tally.0.team', $this->team(5)->label())->where('votes.tally.0.votes', 3));
    }

    public function test_only_organisers_open_and_close_votes(): void
    {
        $this->post('/admin/live/votes', ['vote' => 'declaration', 'state' => 'open'])->assertRedirect('/login');
        $this->actingAs(User::where('role', 'mentor')->first())->post('/admin/live/votes', ['vote' => 'declaration', 'state' => 'open'])->assertForbidden();
        $this->actingAs(User::where('role', 'organiser')->first())->post('/admin/live/votes', ['vote' => 'declaration', 'state' => 'maybe'])->assertSessionHasErrors('state');
        $this->assertSame('off', RoomVote::states(Event::current())['declaration']);
    }

    /* ---------------------------- Remix ---------------------------- */

    public function test_remix_opens_with_the_pitches_and_earns_the_badge_for_the_builder(): void
    {
        $team = $this->team(4);
        $teen = $this->teen($team);
        $this->post("/pass/{$teen->qr_token}/join");
        $other = $this->lines()->firstWhere('team_id', '!=', $team->id);
        $body = ['line_id' => $other->id, 'keep' => 'Explaining why', 'add' => 'A button to ask a person'];

        $this->goTo('rehearse');
        $this->postJson('/team/remix', $body)->assertStatus(423);
        $this->getJson('/team/state')->assertJsonPath('remix.open', false);

        $this->goTo('pitches');
        $this->getJson('/team/state')->assertJsonPath('remix.open', true);
        $this->assertNotContains('remix', Bonus::badges($team));
        $this->postJson('/team/remix', $body)->assertOk()->assertJsonPath('remix.mine.0.source', $other->team->label());
        $this->assertContains('remix', Bonus::badges($team->fresh()));
        $this->assertNotContains('remix', Bonus::badges($other->team), 'The remix badge goes to the team that built on the idea.');

        // Credited to both codes, and saving again replaces rather than adds.
        $this->postJson('/team/remix', [...$body, 'add' => 'A help button'])->assertOk();
        $this->assertSame(1, Remix::count());
        $this->actingAs(User::where('role', 'organiser')->first())->get('/admin/live')
            ->assertInertia(fn ($p) => $p->where('votes.remixes.0.by', $team->label())->where('votes.remixes.0.buildsOn', $other->team->label()));
    }

    public function test_a_team_cannot_remix_itself_or_an_unapproved_line(): void
    {
        $team = $this->team(1);
        $this->goTo('pitches');
        $this->post("/pass/{$this->teen($team)->qr_token}/join");
        $own = DeclarationLine::where('team_id', $team->id)->where('approved', true)->firstOrFail();
        $hidden = DeclarationLine::create(['team_id' => $this->team(3)->id, 'text' => 'Not approved yet', 'approved' => false]);
        $this->postJson('/team/remix', ['line_id' => $own->id, 'keep' => 'abc', 'add' => 'def'])->assertStatus(422);
        $this->postJson('/team/remix', ['line_id' => $hidden->id, 'keep' => 'abc', 'add' => 'def'])->assertStatus(422);
        $this->postJson('/team/remix', ['line_id' => $this->lines()->firstWhere('team_id', '!=', $team->id)->id, 'keep' => str_repeat('x', 201), 'add' => 'def'])->assertStatus(422);
        $this->assertSame(0, Remix::count());
    }

    public function test_remix_text_is_word_filtered_not_blocked(): void
    {
        $team = $this->team(4);
        $this->goTo('pitches');
        $this->post("/pass/{$this->teen($team)->qr_token}/join");
        $line = $this->lines()->firstWhere('team_id', '!=', $team->id);
        $this->postJson('/team/remix', ['line_id' => $line->id, 'keep' => 'Their idea', 'add' => 'Message us on whatsapp'])->assertOk();
        $this->assertNotEmpty(Remix::first()->flags);
    }

    /* ---------------------------- Privacy ---------------------------- */

    public function test_the_purge_keeps_counts_but_not_who_voted(): void
    {
        $this->open('declaration');
        $this->open('peoples_choice');
        $teen = $this->teen($this->team(1));
        $this->post("/pass/{$teen->qr_token}/vote/line/{$this->lines()->first()->id}");
        $this->post("/pass/{$teen->qr_token}/vote/team", ['team_id' => $this->team(2)->id]);
        $this->artisan('genalpha:purge-personal-data', ['--force' => true])->assertSuccessful();
        $this->assertSame(1, DeclarationVote::count());
        $this->assertSame(1, PeoplesChoiceVote::count());
        $this->assertSame(0, DeclarationVote::where('voter', 'like', 'r:%')->count() + PeoplesChoiceVote::where('voter', 'like', 'r:%')->count());
    }

    public function test_the_export_has_the_declaration_and_vote_counts_by_team_only(): void
    {
        $csv = \App\Services\HandoverReport::roomVotesCsv();
        $this->assertStringContainsString('declaration line', $csv);
        $this->assertStringContainsString("people's choice", $csv);
        $this->assertSame("'=SUM(A1)", \App\Services\HandoverReport::cell('=SUM(A1)'));
        $this->assertSame('Plain', \App\Services\HandoverReport::cell('Plain'));
    }
}
