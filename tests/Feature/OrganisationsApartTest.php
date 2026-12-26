<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guardian;
use App\Models\Organisation;
use App\Models\Registration;
use App\Models\User;
use App\Services\BackupService;
use App\Support\Alerts;
use App\Support\Audit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The standing check that organisations stay apart (DECISIONS 134): a customer's organiser and Safeguarding Lead open
 * every staff page there is, taken from the route list so that a new page is covered the day it is added, and none
 * shows anything of the organisation that runs the site. Made-up people only.
 */
class OrganisationsApartTest extends TestCase
{
    use RefreshDatabase;

    /** Pages about the whole site: not for customers at all. */
    private const SITE_ONLY = ['admin/health', 'admin/backups/{name}'];

    private Event $home;

    private Event $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->home = Event::current();
        $org = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy', 'plan' => 'network']);
        $settings = array_merge($this->home->settings, ['slug' => 'innovation-day', 'name' => 'Innovation Day', 'date' => now()->addMonth()->toDateString()]);
        $this->theirs = Event::create(['organisation_id' => $org->id, 'slug' => 'innovation-day', 'name' => 'Innovation Day', 'settings' => $settings, 'status' => Event::PUBLISHED]);
        foreach (['organiser', 'safeguarding_lead'] as $role) {
            User::factory()->create(['name' => "Their {$role}", 'email' => "{$role}@sample.ac.ke", 'email_verified_at' => now(), 'role' => null])->giveRole($role, $this->theirs);
        }
    }

    private function as(string $role, Event $event, Event $open)
    {
        $user = User::withRole($role, $event)->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();
        Event::forgetCurrent();

        return $this->actingAs($user)->withSession([Event::SESSION_KEY => $open->id, 'auth.password_confirmed_at' => time(), 'auth.strong' => true]);
    }

    /** @return list<string> every staff page without a record in its address */
    private function pages(): array
    {
        return collect(Route::getRoutes())->filter(fn ($r) => in_array('GET', $r->methods(), true) && in_array('auth', $r->gatherMiddleware(), true)
            && ! str_contains($r->uri(), '{') && ! in_array($r->uri(), self::SITE_ONLY, true))->map->uri()->unique()->values()->all();
    }

    /** What only the home organisation has: its staff, people, teams, messages and log entries. */
    private function marks(): array
    {
        Event::use($this->home);
        Audit::record('wall.scene', 'HOME-AUDIT-MARK');
        app(\App\Messaging\Messenger::class)->send('parent-of-home@example.com', null, 'Home', 'HOME-MESSAGE-MARK', 'test');
        $marks = collect(['HOME-AUDIT-MARK', 'HOME-MESSAGE-MARK', 'parent-of-home@example.com', $this->home->fresh()->wall_token])
            ->merge(User::staffHere($this->home)->get()->flatMap(fn ($u) => [$u->name, $u->email]))
            ->merge(Registration::query()->pluck('code'))
            ->merge(Registration::query()->pluck('email'))
            ->merge(Guardian::query()->get()->flatMap(fn ($g) => [$g->phone, $g->email]))
            ->merge(DB::table('teams')->where('event_id', $this->home->id)->pluck('join_code'))
            ->filter()->unique()->values()->all();
        Event::forgetCurrent();

        return $marks;
    }

    public function test_no_staff_page_shows_a_customer_anything_of_another_organisation(): void
    {
        $marks = $this->marks();
        $pages = $this->pages();
        $this->assertGreaterThan(30, count($pages));
        $this->assertGreaterThan(100, count($marks));
        $read = 0;
        foreach (['organiser', 'safeguarding_lead'] as $role) {
            foreach ($pages as $uri) {
                $response = $this->as($role, $this->theirs, $this->theirs)->get('/'.$uri);
                $this->assertLessThan(500, $response->getStatusCode(), "/{$uri} as {$role}");
                $body = html_entity_decode($response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $response->streamedContent() : (string) $response->getContent());
                foreach ($marks as $mark) {
                    $this->assertFalse(str_contains($body, $mark), "/{$uri} shows a customer's {$role}: {$mark}");
                }
                $read += $response->getStatusCode() === 200 ? 1 : 0;
            }
        }
        $this->assertGreaterThan(60, $read, 'Most pages must open, or this proves nothing');

        // The marks are real: the home organisation's own Safeguarding Lead does see them.
        $this->as('safeguarding_lead', $this->home, $this->home)->get('/admin/audit')->assertSee('HOME-AUDIT-MARK');
        $this->as('safeguarding_lead', $this->home, $this->home)->get('/admin/messages')->assertSee('HOME-MESSAGE-MARK');
    }

    public function test_opening_the_other_organisations_event_gives_a_customer_nothing(): void
    {
        foreach ($this->pages() as $uri) {
            if (! str_starts_with($uri, 'admin') && ! str_starts_with($uri, 'judge') && ! str_starts_with($uri, 'mentor') && ! str_starts_with($uri, 'present')) {
                continue; // their own account and My day, which says they are nobody here
            }
            $this->as('safeguarding_lead', $this->theirs, $this->home)->get('/'.$uri)->assertForbidden();
        }
    }

    public function test_backups_and_system_health_are_for_those_who_run_the_site(): void
    {
        $name = basename(app(BackupService::class)->run());
        foreach (['organiser', 'safeguarding_lead'] as $role) {
            $this->as($role, $this->theirs, $this->theirs)->get('/admin/health')->assertForbidden();
            $this->as($role, $this->theirs, $this->theirs)->post('/admin/health/test-email')->assertForbidden();
            $this->as($role, $this->theirs, $this->theirs)->post('/admin/backups')->assertForbidden();
            $this->as($role, $this->theirs, $this->theirs)->get("/admin/backups/{$name}")->assertForbidden();
            $this->as($role, $this->theirs, $this->theirs)->get('/admin/settings')->assertInertia(fn ($p) => $p->where('backups', null)->where('auth.user.runsSite', false));
        }
        $this->as('organiser', $this->home, $this->home)->get('/admin/health')->assertOk();
        $this->as('organiser', $this->home, $this->home)->get('/admin/settings')->assertInertia(fn ($p) => $p->where('backups.files.0.name', $name)->where('auth.user.runsSite', true));

        // Safeguarding Lead for a customer, but only an organiser of the site: still no download.
        $both = User::withRole('organiser', $this->home)->first();
        $both->giveRole('safeguarding_lead', $this->theirs);
        Event::forgetCurrent();
        $this->actingAs($both)->withSession([Event::SESSION_KEY => $this->theirs->id, 'auth.password_confirmed_at' => time(), 'auth.strong' => true])
            ->get("/admin/backups/{$name}")->assertForbidden();
        $this->as('safeguarding_lead', $this->home, $this->home)->get("/admin/backups/{$name}")->assertOk();

        // A judge or mentor of the site's own event runs nothing.
        $this->assertFalse(User::withRole('judge', $this->home)->first()->runsSite());
    }

    public function test_each_event_has_its_own_wall_link(): void
    {
        [$ours, $their] = [$this->home->fresh()->wall_token, $this->theirs->fresh()->wall_token];
        $this->assertSame(32, strlen($their));
        $this->assertNotSame($ours, $their);
        $this->get("/wall/{$their}")->assertOk()->assertInertia(fn ($p) => $p->where('event.name', 'Innovation Day'));
        $this->get("/wall/{$ours}/data")->assertOk();
        $this->get('/wall/nothing')->assertNotFound();

        // A new link stops the old one, for this event only.
        $this->as('organiser', $this->theirs, $this->theirs)->post('/admin/wall/link')->assertSessionHas('success');
        $new = $this->theirs->fresh()->wall_token;
        $this->get("/wall/{$their}")->assertNotFound();
        $this->get("/wall/{$new}/data")->assertOk();
        $this->get("/wall/{$ours}")->assertOk();
    }

    public function test_the_installs_own_event_keeps_the_link_in_the_environment(): void
    {
        config(['genalpha.wall_token' => 'the-link-already-on-the-screen', 'event.slug' => 'own-event']);
        $make = fn ($slug) => Event::create(['slug' => $slug, 'name' => $slug, 'settings' => $this->home->settings])->wall_token;
        $this->assertSame('the-link-already-on-the-screen', $make('own-event'));
        $this->assertSame(32, strlen($make('next-event')));
    }

    public function test_every_organisation_hears_of_its_own_waiting_parents_and_only_the_site_of_backups(): void
    {
        $lead = User::withRole('organiser', $this->theirs)->first();
        $home = User::withRole('organiser', $this->home)->first();
        Event::use($this->theirs);
        $teen = new Registration(['role' => 'teen', 'status' => 'pending', 'code' => Registration::nextCode($this->theirs->id, 'teen'), 'first_name' => 'Example', 'child_name' => 'Example', 'age' => 14, 'joining_mode' => 'in_person']);
        $teen->issuePass();
        $teen->save();
        $teen->forceFill(['created_at' => now()->subDays(3)])->save();
        Guardian::create(['registration_id' => $teen->id, 'name' => 'Example', 'phone' => '+254712000901', 'consent_status' => 'pending']);
        Event::forgetCurrent();

        $this->artisan('genalpha:alerts')->assertSuccessful();
        $this->artisan('genalpha:alerts')->assertSuccessful();
        $alerts = $lead->notifications()->get()->pluck('data')->where('kind', 'consent');
        $this->assertCount(1, $alerts);
        $this->assertStringStartsWith('Innovation Day:', $alerts->first()['message']);
        $this->assertSame($this->home->id, Event::current()->id);

        // Over: nobody is asked to chase parents any more.
        $lead->notifications()->delete();
        $this->travel(2)->months();
        $this->artisan('genalpha:alerts');
        $this->assertSame(0, $lead->notifications()->count());

        // Raised while a customer's event is open, it still goes to the site's own organisers.
        Event::use($this->theirs);
        Alerts::raise('backup', 'backup:test', 'The backup failed', 'x', null, 'site');
        $this->assertSame([0, 1], [$lead->notifications()->count(), $home->notifications()->get()->where('data.kind', 'backup')->count()]);
    }
}
