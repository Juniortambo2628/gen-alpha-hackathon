<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** DECISIONS 106: the team session shows every question, with or without teams, so mentors can run it on paper. */
class MentorQuestionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function asMentor()
    {
        $user = User::where('role', 'mentor')->firstOrFail();
        $user->forceFill(['email_verified_at' => now(), 'team_id' => null])->save();

        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_with_no_teams_the_session_still_shows_the_questions(): void
    {
        Team::query()->delete();
        $steps = count(config('decks.'.config('event.challenge').'.steps'));
        $this->asMentor()->get('/mentor')->assertOk()->assertInertia(fn ($p) => $p->component('Mentor/Session')
            ->where('team', null)->has('teams', 0)
            ->has('questions.steps', $steps)->where('questions.steps.1.prompt', config('decks.shape.steps.1.prompt'))
            ->has('quickfire', count(config('workspace.lightning_prompts'))));
    }

    public function test_with_teams_the_questions_are_there_too(): void
    {
        $this->asMentor()->get('/mentor')->assertOk()->assertInertia(fn ($p) => $p->whereNot('team', null)
            ->has('questions.steps')->has('quickfire'));
    }

    public function test_the_questions_go_on_the_hall_screen_for_mentors_and_organisers_only(): void
    {
        Team::query()->delete();
        $this->asMentor()->get('/present/questions')->assertOk()->assertInertia(fn ($p) => $p->component('Present/Questions')
            ->has('template.steps')->has('quickfire')->where('back', '/mentor?section=questions'));
        $judge = User::where('role', 'judge')->firstOrFail();
        $judge->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($judge)->withSession(['auth.password_confirmed_at' => time()])->get('/present/questions')->assertForbidden();
        auth()->logout();
        $this->get('/present/questions')->assertRedirect('/login');
    }

    /** ROADMAP-V5 A7: a mentor placed on a team lands on it, with no team picker; others pick. */
    public function test_a_placed_mentor_lands_on_their_team_without_a_picker(): void
    {
        $mentor = User::where('role', 'mentor')->firstOrFail();
        $team = Team::orderByDesc('number')->firstOrFail();
        $mentor->forceFill(['email_verified_at' => now(), 'team_id' => $team->id])->save();
        $this->actingAs($mentor)->get('/mentor')->assertOk()->assertInertia(fn ($p) => $p
            ->where('team.id', $team->id)->where('canPickTeam', false));

        $this->asMentor()->get('/mentor')->assertInertia(fn ($p) => $p->where('canPickTeam', true));
        $organiser = User::where('role', 'organiser')->firstOrFail();
        $this->actingAs($organiser)->get('/mentor')->assertInertia(fn ($p) => $p->where('canPickTeam', true));
    }

    public function test_old_section_links_go_to_the_new_sections(): void
    {
        $this->asMentor()->get('/mentor?section=lines&team=1')->assertRedirect('/mentor?section=more&team=1&open=lines');
        $this->asMentor()->get('/mentor?section=workspace')->assertRedirect('/mentor?section=now');
        $this->asMentor()->get('/mentor?section=questions')->assertOk();
    }
}
