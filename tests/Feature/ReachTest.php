<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase G: works anywhere, for everyone. */
class ReachTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    public function test_display_settings_apply_before_the_page_draws(): void
    {
        // The saved large-text and high-contrast choice is applied by an inline script in <head>, so no flash.
        $html = $this->get('/')->assertOk()->getContent();
        $head = substr($html, 0, strpos($html, '</head>'));
        $this->assertStringContainsString("localStorage.getItem('ga-display')", $head);
        $this->assertStringContainsString('high-contrast', $head);
        $this->assertStringContainsString('large-text', $head);
    }

    private function kiswahili(bool $on): void
    {
        Event::current()->applyOverrides($on ? ['kiswahili' => true] : []);
        Event::forgetCurrent();
    }

    public function test_kiswahili_is_off_until_an_organiser_switches_it_on(): void
    {
        $this->assertFalse(config('event.kiswahili'), 'Ship Kiswahili switched off until a person has reviewed it.');
        $this->post('/language/sw')->assertNotFound();
        $this->get('/')->assertInertia(fn ($p) => $p->where('languages', null)->where('locale', 'en')
            ->where('content.title', 'The law is about you. *Rewrite it.*'));
    }

    public function test_with_kiswahili_on_a_visitor_can_switch_language(): void
    {
        $this->kiswahili(true);
        $this->get('/')->assertInertia(fn ($p) => $p->where('languages.sw', 'Kiswahili'));
        $this->from('/parents')->post('/language/sw')->assertRedirect('/parents');
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<html lang="sw-KE">', $html);
        $this->get('/')->assertInertia(fn ($p) => $p->where('locale', 'sw')
            ->where('content.title', 'Sheria inakuhusu wewe. *Iandike upya.*')
            ->where('common.register_label', 'Jisajili')
            ->where('content.primary.href', '/register'));
        // Event placeholders still fill in.
        $this->get('/parents')->assertInertia(fn ($p) => $p->where('content.day.3.what', fn ($v) => ! str_contains($v, '{grand_finale_time}')));

        $this->post('/language/en');
        $this->get('/')->assertInertia(fn ($p) => $p->where('locale', 'en'));
        $this->post('/language/fr')->assertNotFound();
    }

    public function test_switching_kiswahili_off_again_returns_everyone_to_english(): void
    {
        $this->kiswahili(true);
        $this->post('/language/sw');
        $this->kiswahili(false);
        $this->get('/')->assertInertia(fn ($p) => $p->where('locale', 'en')->where('content.title', 'The law is about you. *Rewrite it.*'));
    }

    public function test_the_kiswahili_draft_covers_every_english_line_with_the_same_links(): void
    {
        $en = require database_path('content/site.php');
        $sw = require database_path('content/site.sw.php');
        $walk = function (array $a, array $b, string $path) use (&$walk) {
            foreach ($a as $k => $v) {
                $this->assertArrayHasKey($k, $b, "site.sw.php is missing $path.$k");
                if (is_array($v)) {
                    $this->assertIsArray($b[$k], "$path.$k");
                    $walk($v, $b[$k], "$path.$k");
                } elseif (in_array($k, ['href', 'image', 'icon', 'colour', 'ticket'], true)) {
                    $this->assertSame($v, $b[$k], "$path.$k must not be translated");
                }
            }
        };
        $walk($en, $sw, 'site');
    }

    public function test_organisers_switch_kiswahili_on_from_event_settings(): void
    {
        $org = User::withRole('organiser')->first();
        $page = $this->actingAs($org)->get('/admin/settings')->viewData('page')['props'];
        $payload = ['phases' => config('event.run_of_show'), 'kiswahili' => true];
        foreach ($page['fields'] as $k => $f) {
            if ($k !== 'kiswahili') {
                $payload[str_replace('.', '_', $k)] = $f['value'];
            }
        }
        foreach ($page['criteria'] as $c) {
            $payload['weight_'.$c['key']] = $c['weight'];
        }
        $this->actingAs($org)->put('/admin/settings', $payload)->assertSessionHasNoErrors();
        Event::forgetCurrent();
        $this->assertTrue((bool) Event::current()->setting('kiswahili'));
    }

    public function test_french_is_off_until_switched_on_then_a_visitor_can_pick_it(): void
    {
        $this->assertFalse(config('event.french'), 'Ship French switched off until a person has reviewed it.');
        $this->post('/language/fr')->assertNotFound();

        Event::current()->applyOverrides(['french' => true]);
        Event::forgetCurrent();
        $this->get('/')->assertInertia(fn ($p) => $p->where('languages', ['en' => 'English', 'fr' => 'Français']));
        $this->from('/how-it-works')->post('/language/fr')->assertRedirect('/how-it-works');
        $this->assertStringContainsString('<html lang="fr">', $this->get('/')->getContent());
        $this->get('/')->assertInertia(fn ($p) => $p->where('locale', 'fr')
            ->where('content.title', 'La loi parle de toi. *Réécris-la.*')
            ->where('common.sign_in_label', 'Se connecter')
            ->where('content.morning.5.text', fn ($v) => ! str_contains($v, '{')));
        // Kiswahili stays off, so it cannot be picked.
        $this->post('/language/sw')->assertNotFound();
    }

    public function test_with_kiswahili_and_french_on_the_switch_offers_all_three(): void
    {
        Event::current()->applyOverrides(['kiswahili' => true, 'french' => true]);
        Event::forgetCurrent();
        $this->get('/')->assertInertia(fn ($p) => $p->where('languages', ['en' => 'English', 'sw' => 'Kiswahili', 'fr' => 'Français']));
        $this->post('/language/fr');
        $this->post('/language/sw');
        $this->get('/')->assertInertia(fn ($p) => $p->where('locale', 'sw'));
    }

    public function test_the_french_draft_covers_every_english_line_with_the_same_links(): void
    {
        $en = require database_path('content/site.php');
        $fr = require database_path('content/site.fr.php');
        $walk = function (array $a, array $b, string $path) use (&$walk) {
            foreach ($a as $k => $v) {
                $this->assertArrayHasKey($k, $b, "site.fr.php is missing $path.$k");
                if (is_array($v)) {
                    $this->assertIsArray($b[$k], "$path.$k");
                    $walk($v, $b[$k], "$path.$k");
                } elseif (in_array($k, ['href', 'image', 'icon', 'colour', 'ticket', 'id'], true)) {
                    $this->assertSame($v, $b[$k], "$path.$k must not be translated");
                } elseif (preg_match_all('/\{[a-z_]+\}/', (string) $v, $m)) {
                    foreach ($m[0] as $ph) {
                        $this->assertStringContainsString($ph, (string) $b[$k], "$path.$k keeps $ph");
                    }
                }
            }
        };
        $walk($en, $fr, 'site');
    }

    public function test_organisers_switch_french_on_from_event_settings(): void
    {
        $org = User::withRole('organiser')->first();
        $page = $this->actingAs($org)->get('/admin/settings')->viewData('page')['props'];
        $payload = ['phases' => config('event.run_of_show')];
        foreach ($page['fields'] as $k => $f) {
            $payload[str_replace('.', '_', $k)] = $f['value'];
        }
        $payload['french'] = true;
        foreach ($page['criteria'] as $c) {
            $payload['weight_'.$c['key']] = $c['weight'];
        }
        $this->actingAs($org)->put('/admin/settings', $payload)->assertSessionHasNoErrors();
        Event::forgetCurrent();
        $this->assertTrue((bool) Event::current()->setting('french'));
        $this->assertFalse((bool) Event::current()->setting('kiswahili'));
    }

    public function test_how_it_works_walks_the_mentor_led_morning(): void
    {
        $this->get('/how-it-works')->assertInertia(fn ($p) => $p->has('content.steps', 6)->has('content.screens', 3)
            ->where('content.steps.0.title', 'Check in')->where('content.steps.1.title', 'The draw')
            ->where('content.screens.1.title', 'Your choices stay yours'));
        $this->get('/')->assertInertia(fn ($p) => $p->where('common.sign_in_label', 'Sign in'));
    }

    public function test_the_app_can_be_installed_and_works_offline(): void
    {
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('<link rel="manifest" href="/manifest.webmanifest">', $html);
        $manifest = $this->get('/manifest.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->json();
        $this->assertSame('Toto Tech Fest Hackathon', $manifest['name']);
        $this->assertSame('standalone', $manifest['display']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
        $this->assertFileExists(public_path('sw.js'));
    }

    public function test_the_service_worker_never_keeps_private_pages_on_the_device(): void
    {
        $sw = file_get_contents(public_path('sw.js'));
        preg_match('/const KEEP_PAGES = \[(.*?)\];/s', $sw, $m);
        $kept = $m[1];
        $this->assertStringContainsString('check-in', $kept);
        foreach (['safeguarding', 'registrations', 'results', 'judge', 'mentor', 'wall', 'messages', 'settings'] as $private) {
            $this->assertStringNotContainsString($private, $kept, "The service worker must not keep /$private pages on a device.");
        }
        $this->assertStringContainsString("url.pathname === '/logout'", $sw, 'Signing out clears the kept pages.');
    }

    public function test_a_check_in_queued_offline_syncs_with_its_scan_time_and_still_refuses_no_consent(): void
    {
        $org = User::withRole('organiser')->first();
        $teen = Registration::where('role', 'teen')->where('status', 'confirmed')->orderBy('code')->firstOrFail();
        $scanned = now()->subMinutes(20)->startOfSecond();
        $this->actingAs($org)->postJson('/admin/check-in', ['value' => $teen->code, 'scanned_at' => $scanned->toIso8601String()])
            ->assertOk()->assertJsonPath('ok', true);
        $this->assertTrue($teen->fresh()->checked_in_at->equalTo($scanned));

        // A time in the future or long ago is ignored.
        $other = Registration::where('role', 'teen')->where('status', 'confirmed')->orderBy('code')->firstOrFail();
        $this->actingAs($org)->postJson('/admin/check-in', ['value' => $other->code, 'scanned_at' => now()->addDay()->toIso8601String()])->assertOk();
        $this->assertTrue($other->fresh()->checked_in_at->isToday() && $other->fresh()->checked_in_at->lte(now()));

        $pending = Registration::where('status', 'pending_consent')->firstOrFail();
        $this->actingAs($org)->postJson('/admin/check-in', ['value' => $pending->code])
            ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('code', $pending->code);
        $this->assertSame('pending_consent', $pending->fresh()->status);
    }
}
