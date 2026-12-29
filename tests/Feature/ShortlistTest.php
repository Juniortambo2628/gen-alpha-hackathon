<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Registration;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Services\HandoverReport;
use App\Services\Judging;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** DECISIONS 90–91: one challenge, judge panels, every deck scored, the top teams pitch; students added by staff. */
class ShortlistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function judge(int $n = 1, ?string $lens = null): User
    {
        return User::factory()->create(['email' => "panel$n@example.org", 'name' => "Panel $n", 'role' => 'judge', 'judge_lens' => $lens]);
    }

    private function organiser()
    {
        $user = User::withRole('organiser')->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function scores(array $keys, int $value): array
    {
        return array_fill_keys($keys, $value);
    }

    public function test_every_team_takes_the_one_challenge(): void
    {
        $this->assertSame(['shape'], Team::query()->distinct()->pluck('stream')->all());
        $this->assertSame(Team::count(), Team::query()->get()->filter->rates()->count(), 'Every team rates the clauses in the warm-up');
    }

    public function test_a_law_judge_scores_the_rule_and_shared_criteria_but_not_the_prototype(): void
    {
        $judge = $this->judge(1, 'law');
        $keys = array_keys(Judging::criteriaFor(Event::current(), $judge, 'deck'));
        $this->assertContains('rule', $keys);
        $this->assertContains('impact', $keys);
        $this->assertNotContains('build', $keys);
        $this->assertNotContains('feasibility', $keys);

        $team = Team::first();
        $this->actingAs($judge)->post('/judge/scores', ['team_id' => $team->id, 'round' => 'deck', 'criteria' => $this->scores($keys, 4)])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(80.0, (float) Score::where('user_id', $judge->id)->sole()->total);

        $tech = array_keys(Judging::criteriaFor(Event::current(), $this->judge(2, 'tech'), 'deck'));
        $this->assertContains('build', $tech);
        $this->assertNotContains('rule', $tech);
    }

    public function test_only_shortlisted_teams_get_pitch_scores(): void
    {
        $judge = $this->judge();
        $pitch = array_keys(Judging::criteriaFor(Event::current(), $judge, 'pitch'));
        $team = Team::first();

        $this->actingAs($judge)->post('/judge/scores', ['team_id' => $team->id, 'round' => 'pitch', 'criteria' => $this->scores($pitch, 4)])->assertStatus(422);

        $team->forceFill(['shortlisted_at' => now()])->save();
        $this->actingAs($judge)->get('/judge')->assertInertia(fn ($p) => $p->has('rounds.pitch.teams', 1));
        $this->actingAs($judge)->post('/judge/scores', ['team_id' => $team->id, 'round' => 'pitch', 'criteria' => $this->scores($pitch, 4)])->assertRedirect();
        $this->assertSame(1, Score::where('round', 'pitch')->count());
    }

    public function test_the_shortlist_is_suggested_from_deck_scores_and_capped(): void
    {
        $teams = Team::orderBy('id')->get();
        $judge = $this->judge();
        $keys = array_keys(Judging::criteriaFor(Event::current(), $judge, 'deck'));
        foreach ($teams as $i => $team) {
            $this->actingAs($judge)->post('/judge/scores', ['team_id' => $team->id, 'round' => 'deck', 'criteria' => $this->scores($keys, 1 + ($i % 5))]);
        }
        $suggested = Judging::suggestedShortlist(Event::current());
        $this->assertCount(min(5, $teams->count()), $suggested);

        $this->organiser()->post('/admin/results/shortlist', ['teams' => $teams->take(6)->pluck('id')->all()])->assertSessionHasErrors();
        $this->organiser()->post('/admin/results/shortlist', ['teams' => $teams->take(2)->pluck('id')->all()])->assertRedirect();
        $this->assertSame(2, Team::whereNotNull('shortlisted_at')->count());
        $this->organiser()->post('/admin/results/shortlist', ['teams' => []])->assertRedirect();
        $this->assertSame(0, Team::whereNotNull('shortlisted_at')->count());
    }

    public function test_the_final_score_mixes_deck_and_pitch_for_shortlisted_teams(): void
    {
        $team = Team::first();
        $team->scores()->delete();
        $team->forceFill(['shortlisted_at' => now()])->save();
        $judge = $this->judge();
        $e = Event::current();
        $this->actingAs($judge)->post('/judge/scores', ['team_id' => $team->id, 'round' => 'deck', 'criteria' => $this->scores(array_keys(Judging::criteriaFor($e, $judge, 'deck')), 5)]);
        $this->actingAs($judge)->post('/judge/scores', ['team_id' => $team->id, 'round' => 'pitch', 'criteria' => $this->scores(array_keys(Judging::criteriaFor($e, $judge, 'pitch')), 3)]);

        $row = Judging::standings($e)->first(fn ($r) => $r['team']->is($team));
        $this->assertEqualsWithDelta(80.0, $row['final'], 0.01, 'Half deck (100), half pitch (60)');
        $this->assertTrue(Judging::standings($e)->first()['team']->is($team), 'A team with a final score ranks first');
    }

    public function test_staff_add_students_signed_up_with_lawyers_hub_only_with_consent(): void
    {
        $team = Team::first();
        $this->organiser()->post('/admin/check-in/students', ['names' => "Kid One\nKid Two", 'count' => 2, 'age' => 14, 'team_id' => $team->id])
            ->assertSessionHasErrors('consent');

        $before = Registration::where('role', 'teen')->count();
        $this->organiser()->post('/admin/check-in/students', ['names' => "Kid One\nKid Two", 'count' => 2, 'age' => 14, 'team_id' => $team->id, 'consent' => '1'])
            ->assertRedirect()->assertSessionHas('added', fn ($codes) => count($codes) === 2);

        $this->assertSame($before + 2, Registration::where('role', 'teen')->count());
        $new = Registration::where('role', 'teen')->latest('id')->first();
        $this->assertSame('checked_in', $new->status);
        $this->assertSame($team->id, $new->team_id);
        $this->assertNotSame('Kid Two', $new->getRawOriginal('first_name'), 'Names are stored encrypted');
    }

    /** DECISIONS 96: Lawyers Hub holds a desk student's consent, so no screen calls it missing or waiting. */
    public function test_desk_students_show_consent_held_by_lawyers_hub(): void
    {
        $this->organiser()->post('/admin/check-in/students', ['count' => 1, 'consent' => '1']);
        $code = Registration::where('role', 'teen')->latest('id')->value('code');
        $row = fn ($rows) => collect($rows)->firstWhere('code', $code);

        $this->organiser()->get('/admin')->assertInertia(fn ($p) => $p->where('rows', fn ($rows) => $row($rows)['consent'] === 'lawyers_hub'));
        $this->organiser()->get('/admin/registrations')->assertInertia(fn ($p) => $p->where('rows', fn ($rows) => $row($rows)['consent'] === 'lawyers_hub'));

        $lead = User::withRole('safeguarding_lead')->firstOrFail();
        $this->actingAs($lead)->get('/admin/safeguarding')->assertInertia(fn ($p) => $p->where('rows', fn ($rows) => $row($rows)['consent'] === 'lawyers_hub'));

        $csv = HandoverReport::registrationsCsv();
        $this->assertMatchesRegularExpression('/^'.preg_quote($code, '/').',teen,checked_in,[^\n]*,lawyers_hub,/m', $csv);
        // A teen who signed up here still shows the parent's answer.
        $this->assertSame('given', Registration::where('role', 'teen')->whereHas('guardian', fn ($q) => $q->where('consent_status', 'given'))->first()->consentStatus());
    }

    public function test_public_sign_up_is_closed_unless_switched_on(): void
    {
        config(['genalpha.public_signup' => false]);
        $this->get('/register')->assertOk()->assertInertia(fn ($p) => $p->component('Public/Register')->where('open', false));
        $this->post('/register', [])->assertForbidden();
    }

    public function test_students_added_at_the_desk_get_printable_pass_cards(): void
    {
        $this->organiser()->get('/admin/check-in/pass-cards.pdf')->assertNotFound(); // nobody added at the desk yet

        $this->organiser()->post('/admin/check-in/students', ['names' => "Kid One\nKid Two", 'age' => 12, 'consent' => '1']);
        $codes = Registration::where('role', 'teen')->latest('id')->take(2)->pluck('code');

        $pdf = $this->organiser()->get('/admin/check-in/pass-cards.pdf')->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->organiser()->get('/admin/check-in/pass-cards.pdf?codes='.$codes->implode(','))->assertOk();
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'students.cards')->count());

        // The card's QR opens the student's own pass, and the pass joins their team once they have one.
        $student = Registration::where('code', $codes->first())->sole();
        $student->update(['team_id' => Team::first()->id]);
        $this->get("/pass/{$student->qr_token}")->assertOk();
        $this->post("/pass/{$student->qr_token}/join")->assertRedirect('/team');

        $mentor = User::withRole('mentor')->first();
        $this->actingAs($mentor)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/check-in/pass-cards.pdf')->assertForbidden();
    }
}
