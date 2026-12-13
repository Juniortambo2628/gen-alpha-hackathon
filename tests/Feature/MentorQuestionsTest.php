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
}
