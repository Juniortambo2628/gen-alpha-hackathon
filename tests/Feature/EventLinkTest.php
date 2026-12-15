<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Kiosk;
use App\Models\Organisation;
use App\Models\Registration;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Tenancy, stage 2 (ROADMAP-V5 B1, DECISIONS 118): the event comes from the link, and a stale tab cannot write. */
class EventLinkTest extends TestCase
{
    use RefreshDatabase;

    private Event $home;

    private Event $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->home = Event::current();
        $school = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy', 'plan' => 'school']); // kiosks need School (DECISIONS 131)
        $settings = array_merge($this->home->settings, ['slug' => 'innovation-day', 'name' => 'Innovation Day']);
        $this->other = Event::create(['organisation_id' => $school->id, 'slug' => 'innovation-day', 'name' => 'Innovation Day', 'settings' => $settings]);
        Event::forgetCurrent();
    }

    private function slugOnPage(string $url = '/school'): ?string
    {
        $slug = null;
        $this->get($url)->assertOk()->assertInertia(function ($p) use (&$slug) {
            $slug = $p->toArray()['props']['eventSlug'];
        });

        return $slug;
    }

    public function test_without_a_link_the_installs_own_event_is_shown(): void
    {
        $this->assertSame($this->home->slug, $this->slugOnPage());
    }

    public function test_an_event_link_opens_that_event_then_the_page(): void
    {
        $this->get('/e/innovation-day/school?ref=poster')->assertRedirect('/school?ref=poster');
        $this->assertSame($this->other->id, session(Event::SESSION_KEY));
        $this->assertSame('innovation-day', $this->slugOnPage());
        $this->get('/e/innovation-day')->assertRedirect('/');
        // Another link switches back.
        $this->get('/e/'.$this->home->slug.'/participant')->assertRedirect('/participant');
        $this->assertSame($this->home->slug, $this->slugOnPage());
    }

    public function test_an_unknown_event_is_not_found_and_links_stay_on_this_site(): void
    {
        $this->get('/e/no-such-event/school')->assertNotFound();
        $this->get('/e/innovation-day//elsewhere.example/x')->assertRedirect('/elsewhere.example/x');
        $this->get('/e/innovation-day/%5C%5Celsewhere.example')->assertRedirect('/elsewhere.example');
    }

    public function test_saves_land_in_the_chosen_event(): void
    {
        $this->get('/e/innovation-day/participant');
        $this->post('/participant', [
            'full_name' => 'Wanjiru Example', 'age' => 21, 'email' => 'wanjiru.example@example.org', 'phone' => '0712 000 444',
            'media_consent' => 'opt_in', 'participation_ack' => true, 'conduct_ack' => true, 'privacy_ack' => true,
        ], ['X-Hatua-Event' => 'innovation-day'])->assertRedirect('/participant');
        $r = Registration::where('consent_basis', 'self')->latest('id')->firstOrFail();
        $this->assertSame($this->other->id, $r->event_id);
    }

    public function test_a_tab_left_on_another_event_cannot_save(): void
    {
        $this->get('/e/innovation-day/participant');
        $before = Registration::count();
        $data = ['full_name' => 'Wanjiru Example', 'age' => 21, 'email' => 'w@example.org', 'phone' => '0712 000 444',
            'media_consent' => 'opt_in', 'participation_ack' => true, 'conduct_ack' => true, 'privacy_ack' => true];
        // A JSON call from that tab.
        $this->postJson('/participant', $data, ['X-Hatua-Event' => $this->home->slug])
            ->assertStatus(409)->assertJsonFragment(['message' => 'This tab shows another event than the one this browser has open now. Reload the page, then try again.']);
        // An Inertia form from that tab: the page reloads instead.
        $this->post('/participant', $data, ['X-Hatua-Event' => $this->home->slug, 'X-Inertia' => 'true', 'Referer' => url('/participant')])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', url('/participant'));
        // Somewhere else as the referer: back to the home page, never off the site.
        $this->post('/participant', $data, ['X-Hatua-Event' => $this->home->slug, 'X-Inertia' => 'true', 'Referer' => 'https://elsewhere.example/x'])
            ->assertHeader('X-Inertia-Location', url('/'));
        $this->assertSame($before, Registration::count());
        // Reading is fine.
        $this->get('/participant', ['X-Hatua-Event' => $this->home->slug])->assertOk();
    }

    public function test_a_pass_opens_its_own_event(): void
    {
        $r = Registration::where('event_id', $this->home->id)->where('status', 'confirmed')->whereNotNull('qr_token')->firstOrFail();
        $r->forceFill(['event_id' => $this->other->id])->save();
        $this->get('/pass/'.$r->qr_token)->assertOk();
        $this->assertSame($this->other->id, session(Event::SESSION_KEY));
    }

    public function test_a_kiosk_start_link_opens_the_kiosks_event(): void
    {
        $organiser = User::withRole('organiser')->firstOrFail();
        $organiser->forceFill(['email_verified_at' => now()])->save();
        $organiser->giveRole('organiser', $this->other); // the other event is another organisation's (DECISIONS 120)
        $this->actingAs($organiser)->get('/e/innovation-day/admin/kiosks')->assertRedirect('/admin/kiosks');
        $this->post('/admin/kiosks', ['name' => 'Gate'], ['X-Hatua-Event' => 'innovation-day'])->assertRedirect('/admin/kiosks');
        $this->assertSame($this->other->id, Kiosk::firstOrFail()->event_id);
        $token = basename(session('kiosk_start.url'));

        // A tablet that never opened the event.
        auth()->logout();
        $this->flushSession();
        $this->post("/kiosk/start/{$token}")->assertRedirect('/kiosk');
        $this->assertSame($this->other->id, session(Event::SESSION_KEY));
    }

    public function test_a_chosen_event_that_is_gone_falls_back(): void
    {
        $this->get('/e/innovation-day/school');
        DB::table('events')->where('id', $this->other->id)->delete();
        $this->assertSame($this->home->slug, $this->slugOnPage());
        $this->assertNull(session(Event::SESSION_KEY));
    }

    public function test_an_event_needs_an_organisation(): void
    {
        $this->expectException(QueryException::class);
        DB::table('events')->insert(['slug' => 'orphan', 'name' => 'Orphan', 'settings' => '{}']);
    }
}
