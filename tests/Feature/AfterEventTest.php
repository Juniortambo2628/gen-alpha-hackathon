<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Registration;
use App\Models\Team;
use App\Models\User;
use App\Services\CertificateService;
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
        $this->actingAs($this->organiser())->post("/admin/ideas/publish", ["published" => true])->assertSessionHasNoErrors();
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
        $msg = CertificateService::message('GenAlpha Hackathon', 'T-0001', $long);
        $this->assertStringContainsString(route('ideas'), $msg);
        $this->assertSame(2, CertificateService::smsParts($msg));

        // A message that just fits one SMS stays one SMS, so the link is left out.
        $url = 'https://x.ke/'.str_repeat('c', 50);
        $short = CertificateService::message('GA', 'T-1', $url);
        $this->assertSame(1, CertificateService::smsParts($short));
        $this->assertStringNotContainsString(route('ideas'), $short);
    }
}
