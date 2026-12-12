<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Rating;
use App\Models\User;
use App\Services\MyDay;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Tests\TestCase;

/** Roadmap v4: "My day", where every staff login lands. */
class MyDayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        DatabaseNotification::query()->delete();
    }

    private function user(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    private function page(User $user): array
    {
        return $this->actingAs($user)->get('/my-day')->assertOk()->viewData('page')['props'];
    }

    public function test_every_staff_role_lands_on_my_day(): void
    {
        foreach (['organiser', 'safeguarding_lead', 'judge', 'mentor'] as $role) {
            $this->assertSame('my-day', $this->user($role)->homeRoute());
            $this->assertSame('MyDay', $this->actingAs($this->user($role))->get('/my-day')->assertOk()->viewData('page')['component']);
        }
        auth()->logout();
        $this->get('/my-day')->assertRedirect('/login');
    }

    public function test_every_task_is_one_link_and_at_most_three_steps(): void
    {
        foreach (['organiser', 'safeguarding_lead', 'judge', 'mentor'] as $role) {
            $tasks = $this->page($this->user($role))['tasks'];
            $this->assertNotEmpty($tasks, $role);
            foreach ($tasks as $t) {
                $this->assertLessThanOrEqual(MyDay::MAX_STEPS, $t['steps'], "$role: {$t['id']}");
                $this->assertStringStartsWith('/', $t['href'], "$role: {$t['id']}");
            }
        }
    }

    public function test_tasks_follow_the_data(): void
    {
        $event = Event::current();
        $waiting = $event->registrations()->where('role', 'teen')->where('status', 'pending_consent')->count();
        $tasks = collect($this->page($this->user('organiser'))['tasks'])->keyBy('id');
        $this->assertSame($waiting ?: null, $tasks['consent']['count'] ?? null);

        $event->registrations()->where('status', 'pending_consent')->update(['status' => 'confirmed']);
        $event->registrations()->where('role', '!=', 'teen')->update(['cleared' => true]);
        $tasks = collect($this->page($this->user('organiser'))['tasks'])->keyBy('id');
        $this->assertTrue($tasks['consent']['done']);
        $this->assertTrue($tasks['clear']['done']);

        $mentor = $this->user('mentor');
        $team = $event->teams()->orderBy('number')->first();
        $mentor->update(['team_id' => $team->id]);
        Rating::query()->where('team_id', $team->id)->update(['confirmed_at' => null]);
        Rating::create(['team_id' => $team->id, 'clause' => array_key_first($event->setting('clauses')).'-x', 'colour' => 'red']);
        $mine = collect($this->page($mentor)['tasks'])->keyBy('id');
        $this->assertSame(Rating::where('team_id', $team->id)->whereNull('confirmed_at')->count(), $mine['ratings']['count']);
        $this->assertSame('/mentor?section=ratings', $mine['ratings']['href']);
    }

    public function test_no_teen_names_reach_the_page(): void
    {
        // The demo teen and parent names, as VisibilityTest checks them on the other staff pages.
        foreach (['organiser', 'judge', 'mentor'] as $role) {
            $html = $this->actingAs($this->user($role))->get('/my-day')->getContent();
            $this->assertStringNotContainsString('Amani', $html, $role);
            $this->assertStringNotContainsString('Sample Parent', $html, $role);
        }
    }

    public function test_organisers_send_one_way_notices_to_staff_only(): void
    {
        $this->actingAs($this->user('organiser'))->post('/my-day/notices', ['to' => 'judges', 'title' => 'Pitches in 10 minutes', 'message' => 'Toto Tank', 'urgent' => true])->assertRedirect();
        $notices = $this->page($this->user('judge'))['notices'];
        $this->assertSame('Pitches in 10 minutes', $notices[0]['title']);
        $this->assertTrue($notices[0]['urgent']);
        $this->assertSame([], $this->page($this->user('mentor'))['notices']);

        // Its own rate limit, not shared with the bell's polling (which made a busy organiser's notice fail).
        foreach (range(1, 12) as $i) {
            $this->actingAs($this->user('organiser'))->getJson('/notifications')->assertOk();
        }
        $this->actingAs($this->user('organiser'))->post('/my-day/notices', ['to' => 'staff', 'title' => 'Lunch'])->assertRedirect();

        // Judges and mentors cannot send; nobody can reply (there is no route for it).
        $this->actingAs($this->user('judge'))->post('/my-day/notices', ['to' => 'staff', 'title' => 'x'])->assertForbidden();
        $this->actingAs($this->user('mentor'))->post('/my-day/notices', ['to' => 'staff', 'title' => 'x'])->assertForbidden();
        $this->actingAs($this->user('organiser'))->post('/my-day/notices', ['to' => 'teens', 'title' => 'x'])->assertSessionHasErrors('to');
    }

    public function test_the_information_centre_has_the_rules_and_the_venue(): void
    {
        $info = $this->page($this->user('mentor'))['info'];
        $ids = array_column($info['sections'], 'id');
        $this->assertContains('rules', $ids);
        $this->assertContains('safeguarding', $ids);
        $this->assertStringContainsString('Cherengani Hall', json_encode($info));
    }

    /** DECISIONS 102: every role's day, step by step, in order, each page one the role can open. */
    public function test_every_role_has_a_step_by_step_guide_to_pages_it_can_open(): void
    {
        $expect = [
            'mentor' => ['Open Team Workspace', 'Hand the screen'],
            'judge' => ['Practice deck', 'Pitches'],
            'organiser' => ['Run team draw', 'Next phase', 'Print Their Pass Cards'],
            'safeguarding_lead' => ['Lawyers Hub', 'Consent and safeguarding'],
        ];
        foreach ($expect as $role => $words) {
            $user = $this->user($role);
            $guide = $this->page($user)['guide'];
            $this->assertGreaterThanOrEqual(4, count($guide), $role);
            $text = json_encode($guide);
            foreach ($words as $w) {
                $this->assertStringContainsString($w, $text, "$role guide mentions $w");
            }
            foreach ($guide as $step) {
                $this->assertNotEmpty($step['title']);
                $this->assertNotEmpty($step['text']);
                if (isset($step['href'])) {
                    $this->actingAs($user)->get($step['href'])->assertOk();
                }
            }
        }
    }
}
