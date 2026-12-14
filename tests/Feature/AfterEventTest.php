<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\FeedbackResponse;
use App\Models\LiveState;
use App\Models\Registration;
use App\Models\Team;
use App\Models\User;
use App\Services\CertificateService;
use App\Services\Feedback;
use App\Services\HandoverReport;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase H: closing the loop after the event. */
class AfterEventTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function organiser(): User
    {
        return User::where('role', 'organiser')->first();
    }

    public function test_the_ideas_page_stays_empty_until_an_organiser_publishes_it(): void
    {
        $this->get('/ideas')->assertOk()->assertInertia(fn ($p) => $p->component('Public/Ideas')->where('published', false)->where('teams', []));
        $this->actingAs($this->organiser())->post('/admin/ideas/publish', ['published' => true])->assertRedirect();
        auth()->logout();
        $this->get('/ideas')->assertInertia(fn ($p) => $p->where('published', true)->has('teams', 6)
            ->where('teams.0.title', 'The Rule Rewriters')->where('teams.0.response', null));
    }

    public function test_organisers_post_a_response_per_team(): void
    {
        $team = Team::where('number', 2)->firstOrFail();
        $url = "/admin/ideas/{$team->id}";
        $this->post($url, ['response' => 'x'])->assertRedirect('/login');
        $this->actingAs(User::where('role', 'mentor')->first())->post($url, ['response' => 'x'])->assertForbidden();
        $this->actingAs(User::where('role', 'judge')->first())->get('/admin/ideas')->assertForbidden();
        $this->actingAs($this->organiser())->post($url, ['response' => str_repeat('x', 1501)])->assertSessionHasErrors('response');
        $this->actingAs($this->organiser())->post($url, ['response' => 'Your idea is in the draft regulations.'])->assertSessionHasNoErrors();
        $this->assertSame('Your idea is in the draft regulations.', $team->fresh()->ideas_response);
        $this->assertNotNull($team->fresh()->ideas_response_at);
        $this->actingAs($this->organiser())->post('/admin/ideas/publish', ['published' => true])->assertSessionHasNoErrors();
        $this->get('/ideas')->assertInertia(fn ($p) => $p->where('published', true)->where('teams.1.response', 'Your idea is in the draft regulations.'));
    }

    public function test_the_ideas_page_never_shows_a_name(): void
    {
        $this->actingAs($this->organiser())->post('/admin/ideas/publish', ['published' => true]);
        auth()->logout();
        $html = json_encode($this->get('/ideas')->viewData('page')['props']);
        foreach (Registration::whereNotNull('first_name')->where('first_name', '!=', '')->get() as $r) {
            $this->assertStringNotContainsString($r->first_name, $html);
            $this->assertStringNotContainsString($r->code, $html);
        }
    }

    public function test_the_certificate_sms_links_the_ideas_page_only_at_no_extra_cost(): void
    {
        $long = 'https://genalpha.okjtech.co.ke/pass/'.str_repeat('a', 40).'/certificate.pdf';
        $msg = CertificateService::message('Toto Tech Fest Hackathon', 'T-0001', $long);
        $this->assertStringContainsString(route('ideas'), $msg);
        $this->assertSame(2, CertificateService::smsParts($msg));

        // A message that just fits one SMS stays one SMS, so the link is left out.
        $url = 'https://x.ke/'.str_repeat('c', 50);
        $short = CertificateService::message('GA', 'T-1', $url);
        $this->assertSame(1, CertificateService::smsParts($short));
        $this->assertStringNotContainsString(route('ideas'), $short);
    }

    /* ------------------------- Anonymous feedback ------------------------- */

    private function teen(int $team = 1, int $nth = 0): Registration
    {
        $teen = Team::where('number', $team)->firstOrFail()->teens()->orderBy('code')->get()[$nth];
        $teen->forceFill(['status' => 'checked_in'])->issuePass();
        $teen->save();

        return $teen;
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

    private function answers(int $v = 4): array
    {
        return array_fill_keys(array_keys(config('workspace.feedback.questions')), $v);
    }

    public function test_feedback_opens_only_from_the_closing_phase(): void
    {
        $teen = $this->teen();
        $url = "/pass/{$teen->qr_token}/feedback";
        $this->get("/pass/{$teen->qr_token}")->assertInertia(fn ($p) => $p->where('feedbackUrl', null));
        $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->component('Public/Feedback')->where('open', false)->has('form.questions', 5));
        $this->post($url, ['answers' => $this->answers()])->assertSessionHasErrors('feedback');

        $this->goTo('pitches');
        $this->post($url, ['answers' => $this->answers()])->assertSessionHasErrors('feedback');
        $this->goTo('close');
        $this->get("/pass/{$teen->qr_token}")->assertInertia(fn ($p) => $p->where('feedbackUrl', url($url)));
        $this->post($url, ['answers' => $this->answers()])->assertSessionHasNoErrors();
        $this->assertSame(1, FeedbackResponse::count());

        // Once the run of show has finished it stays open.
        $live = LiveState::for(Event::current());
        $live->apply('next', count(Event::current()->phases()));
        $this->assertTrue(Feedback::isOpen(Event::current()));
    }

    public function test_only_checked_in_teens_give_feedback_from_a_pass(): void
    {
        $this->goTo('close');
        $teen = Team::where('number', 1)->firstOrFail()->teens()->orderBy('code')->first();
        $teen->forceFill(['status' => 'confirmed'])->issuePass();
        $teen->save();
        $this->get("/pass/{$teen->qr_token}/feedback")->assertNotFound();
        $this->post("/pass/{$teen->qr_token}/feedback", ['answers' => $this->answers()])->assertNotFound();
    }

    public function test_one_response_per_pass_with_no_name_code_or_team_stored(): void
    {
        $this->goTo('close');
        $teen = $this->teen();
        $url = "/pass/{$teen->qr_token}/feedback";
        $this->post($url, ['answers' => $this->answers(5), 'comment' => 'Loved it. Call Wanjiku on 0712 345 678'])->assertSessionHasNoErrors();
        $this->post($url, ['answers' => $this->answers(1)])->assertSessionHasErrors('feedback');
        $this->get($url)->assertInertia(fn ($p) => $p->where('sent', true));

        // The same teen on their phone in the team workspace is still one pass.
        $this->post("/pass/{$teen->qr_token}/join");
        $this->getJson('/team/state')->assertJsonPath('feedback.sent', true)->assertJsonPath('feedback.byPass', true);
        $this->postJson('/team/feedback', ['answers' => $this->answers(2)])->assertStatus(422);

        $this->assertSame(1, FeedbackResponse::count());
        $row = FeedbackResponse::first();
        $raw = json_encode(\DB::table('feedback_responses')->first());
        foreach ([$teen->code, $teen->first_name, (string) $teen->id === '1' ? 'r:1' : 'r:'.$teen->id, $teen->qr_token] as $needle) {
            $this->assertStringNotContainsString($needle, $raw);
        }
        $this->assertArrayNotHasKey('team_id', (array) \DB::table('feedback_responses')->first());
        $this->assertArrayNotHasKey('registration_id', (array) \DB::table('feedback_responses')->first());
        $this->assertSame(64, strlen(\DB::table('feedback_responses')->value('voter_hash')));
        $this->assertSame('pending', $row->comment_status);
        $this->assertEqualsCanonicalizing(['name', 'phone'], $row->flags);
        $this->assertSame(5, $row->answers['enjoy']);
    }

    public function test_a_main_screen_gives_feedback_once(): void
    {
        $team = Team::where('number', 2)->firstOrFail();
        $this->post('/join', ['join_code' => $team->joinCode()])->assertRedirect('/team');
        $this->getJson('/team/state')->assertJsonPath('feedback.open', false);
        $this->postJson('/team/feedback', ['answers' => $this->answers()])->assertStatus(422);
        $this->goTo('close');
        $this->getJson('/team/state')->assertJsonPath('feedback.open', true)->assertJsonPath('feedback.byPass', false);
        $this->postJson('/team/feedback', ['answers' => $this->answers()])->assertOk()->assertJsonPath('feedback.sent', true);
        $this->postJson('/team/feedback', ['answers' => $this->answers()])->assertStatus(422);
        $this->assertSame(1, FeedbackResponse::count());
    }

    public function test_feedback_takes_only_the_fixed_scale_and_a_short_comment(): void
    {
        $this->goTo('close');
        $url = "/pass/{$this->teen()->qr_token}/feedback";
        $missing = $this->answers();
        unset($missing['heard']);
        $this->post($url, ['answers' => $missing])->assertSessionHasErrors('answers.heard');
        $this->post($url, ['answers' => ['enjoy' => 6] + $this->answers()])->assertSessionHasErrors('answers.enjoy');
        $this->post($url, ['answers' => ['enjoy' => 0] + $this->answers()])->assertSessionHasErrors('answers.enjoy');
        $this->post($url, ['answers' => $this->answers(), 'comment' => str_repeat('a', 281)])->assertSessionHasErrors('comment');
        $this->post($url, ['answers' => $this->answers() + ['extra' => 3], 'comment' => '  '])->assertSessionHasNoErrors();
        $row = FeedbackResponse::first();
        $this->assertSame(array_keys(config('workspace.feedback.questions')), array_keys($row->answers));
        $this->assertNull($row->comment);
        $this->assertSame('none', $row->comment_status);
    }

    public function test_comments_reach_results_and_the_hand_over_only_once_approved(): void
    {
        $this->goTo('close');
        $this->post("/pass/{$this->teen(1, 0)->qr_token}/feedback", ['answers' => $this->answers(5), 'comment' => 'More time for the pitch deck please.']);
        $this->post("/pass/{$this->teen(1, 1)->qr_token}/feedback", ['answers' => $this->answers(2), 'comment' => '=HYPERLINK("x")']);
        [$a, $b] = FeedbackResponse::orderBy('id')->get()->all();

        $this->actingAs($this->organiser())->get('/admin/results')->assertInertia(fn ($p) => $p
            ->where('feedback.count', 2)->where('feedback.questions.0.average', 3.5)->where('feedback.questions.0.spread', [0, 1, 0, 0, 1])
            ->has('feedback.pending', 2)->has('feedback.approved', 0));
        $this->assertStringNotContainsString('More time', HandoverReport::feedbackCsv());
        $this->assertSame([], (new HandoverReport)->data()['feedback']['comments']);

        auth()->logout();
        $this->actingAs(User::where('role', 'mentor')->first())->post("/admin/feedback/{$a->id}", ['status' => 'approved'])->assertForbidden();
        $this->actingAs($this->organiser())->post("/admin/feedback/{$a->id}", ['status' => 'approved'])->assertRedirect();
        $this->actingAs($this->organiser())->post("/admin/feedback/{$b->id}", ['status' => 'approved'])->assertRedirect();
        $this->actingAs($this->organiser())->post("/admin/feedback/{$b->id}", ['status' => 'bogus'])->assertSessionHasErrors('status');

        $csv = HandoverReport::feedbackCsv();
        $this->assertStringContainsString('More time for the pitch deck please.', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv); // formula guard
        $this->assertStringContainsString('"How much did you enjoy today?",3.5,2,0,1,0,0,1', $csv);
        $this->assertSame(['More time for the pitch deck please.', '=HYPERLINK("x")'], (new HandoverReport)->data()['feedback']['comments']);
        $this->post("/admin/feedback/{$b->id}", ['status' => 'hidden']);
        $this->assertSame(['More time for the pitch deck please.'], (new HandoverReport)->data()['feedback']['comments']);
        $html = view('pdf.handover', (new HandoverReport)->data() + ['logos' => ['festival' => '', 'lawyershub' => '', 'state' => '']])->render();
        $this->assertStringContainsString('What the teens thought of the day', $html);
        $this->assertStringContainsString('More time for the pitch deck please.', $html);
        $this->assertStringNotContainsString('HYPERLINK', $html);
        $this->assertNotEmpty((new HandoverReport)->pdf()->output());
    }

    public function test_the_purge_keeps_feedback_but_drops_the_hash(): void
    {
        $this->goTo('close');
        $this->post("/pass/{$this->teen()->qr_token}/feedback", ['answers' => $this->answers()]);
        $this->artisan('genalpha:purge-personal-data', ['--force' => true])->assertSuccessful();
        $this->assertSame(1, FeedbackResponse::count());
        $this->assertNull(\DB::table('feedback_responses')->value('voter_hash'));
    }
}
