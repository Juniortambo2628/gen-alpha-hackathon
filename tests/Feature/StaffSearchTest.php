<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organisation;
use App\Models\Registration;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The staff header's search (DECISIONS 135): what each person may see, of the event that is open, and no child's name. */
class StaffSearchTest extends TestCase
{
    use RefreshDatabase;

    private Event $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->home = Event::current();
    }

    private function find(string $q, string $role = 'organiser', ?Event $event = null): array
    {
        $event ??= $this->home;
        $user = User::withRole($role, $event)->firstOrFail();
        Event::forgetCurrent();

        return $this->actingAs($user)->withSession([Event::SESSION_KEY => $event->id])->getJson('/admin/search?q='.urlencode($q))->assertOk()->json('items');
    }

    public function test_it_finds_codes_teams_staff_and_events(): void
    {
        $teen = $this->home->registrations()->where('role', 'teen')->first();
        $hit = $this->find($teen->code)[0];
        $this->assertSame([$teen->code, 'Registrations', "/admin/registrations?role=teen&find={$teen->code}"], [$hit['title'], $hit['group'], $hit['to']]);

        $adult = $this->home->registrations()->whereIn('role', Registration::ADULT_ROLES)->whereNotNull('full_name')->first();
        $this->assertContains("/admin/registrations?role=adults&find={$adult->code}", array_column($this->find($adult->full_name), 'to'));

        $team = $this->home->teams()->first();
        foreach (["Team {$team->number}", "team{$team->number}", (string) $team->number] as $q) {
            $this->assertContains("/admin/teams/{$team->id}/workspace", array_column($this->find($q), 'to'), $q);
        }

        $judge = User::withRole('judge', $this->home)->first();
        $this->assertContains('/admin/staff?find='.urlencode($judge->email), array_column($this->find($judge->email), 'to'));
        $this->assertContains(url("/e/{$this->home->slug}/admin"), array_column($this->find(mb_substr($this->home->name, 0, 6)), 'to'));
    }

    public function test_a_childs_name_is_never_searched_or_shown(): void
    {
        $teen = $this->home->registrations()->where('role', 'teen')->with('guardian')->whereNotNull('first_name')->get()->first(fn ($r) => $r->guardian);
        foreach (['organiser', 'safeguarding_lead'] as $role) {
            $this->assertStringNotContainsString($teen->first_name, json_encode($this->find($teen->code, $role)));
            foreach ([$teen->first_name, $teen->guardian->name, $teen->guardian->phone] as $private) {
                $this->assertNotContains($teen->code, array_column($this->find($private, $role), 'title'));
            }
        }
    }

    public function test_another_organisation_finds_only_its_own(): void
    {
        $org = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy', 'plan' => 'network']);
        $theirs = Event::create(['organisation_id' => $org->id, 'slug' => 'innovation-day', 'name' => 'Innovation Day', 'settings' => $this->home->settings]);
        User::factory()->create(['name' => 'Head Example', 'email' => 'head@sample.ac.ke', 'email_verified_at' => now(), 'role' => null])->giveRole('organiser', $theirs);
        foreach (['T-', 'M-', 'Team 1', $this->home->name, User::withRole('judge', $this->home)->first()->email] as $q) {
            $this->assertSame([], $this->find($q, 'organiser', $theirs), $q);
        }
        $this->assertSame(['Head Example'], array_column($this->find('head@'  , 'organiser', $theirs), 'title'));
        $this->assertSame([], $this->find('Innovation'));
    }

    public function test_short_or_wild_words_find_nothing_and_judges_have_no_records(): void
    {
        foreach (['', ' ', 'T', '%%', '__'] as $q) {
            $this->assertSame([], $this->find($q), "'{$q}'");
        }
        foreach (['judge', 'mentor'] as $role) {
            $this->actingAs(User::withRole($role, $this->home)->first())->getJson('/admin/search?q=T-0')->assertForbidden();
        }
    }
}
