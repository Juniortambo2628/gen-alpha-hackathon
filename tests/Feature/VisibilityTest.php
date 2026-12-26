<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function user(string $role): User
    {
        return User::withRole($role)->first();
    }

    public function test_organiser_sees_codes_not_names(): void
    {
        $res = $this->actingAs($this->user('organiser'))->get('/admin/registrations?role=teen')->assertOk();
        $res->assertInertia(fn ($p) => $p->component('Admin/Registrations')->where('rows.0.code', 'T-0001')->missing('rows.0.name'));
        $this->assertStringNotContainsString('Amani', $res->getContent());
        $this->assertStringNotContainsString('Sample Parent', $res->getContent());

        $this->actingAs($this->user('organiser'))->get('/admin')->assertOk()->assertDontSee('Amani');
    }

    public function test_only_safeguarding_lead_sees_names(): void
    {
        $this->actingAs($this->user('organiser'))->get('/admin/safeguarding')->assertForbidden();
        $this->actingAs($this->user('judge'))->get('/admin/safeguarding')->assertForbidden();

        $this->actingAs($this->user('safeguarding_lead'))->get('/admin/safeguarding')->assertOk()
            ->assertInertia(fn ($p) => $p->where('rows.0.firstName', 'Amani')->has('rows.0.guardianPhone'));
        $this->actingAs($this->user('safeguarding_lead'))->get('/admin/registrations?role=teen')
            ->assertInertia(fn ($p) => $p->where('rows.0.name', 'Amani'));
    }

    public function test_judges_and_mentors_cannot_open_the_dashboard(): void
    {
        $this->actingAs($this->user('judge'))->get('/admin')->assertForbidden();
        $this->actingAs($this->user('mentor'))->get('/admin/registrations')->assertForbidden();
        $this->actingAs($this->user('judge'))->get('/judge')->assertOk()->assertDontSee('Amani');
    }

    public function test_wall_needs_token_and_shows_no_names(): void
    {
        Event::current()->forceFill(['wall_token' => 'secret-token'])->save();
        $this->get('/wall/wrong')->assertNotFound();
        $res = $this->get('/wall/secret-token/data')->assertOk()->assertJsonStructure(['clauses', 'lines', 'teamsCaptured']);
        $this->assertStringNotContainsString('Amani', $res->getContent());
        // Only approved lines are shown.
        $this->assertCount(4, $res->json('lines'));
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/judge')->assertRedirect('/login');
    }
}
