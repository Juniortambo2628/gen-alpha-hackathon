<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organisation;
use App\Support\Brand;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Hatua's product page (ROADMAP-V5 D1, DECISIONS 127): the Hatua site's front page, with the plans. */
class ProductPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hatua.base_domain' => 'hatua.test', 'app.url' => 'https://hatua.test']);
        $this->seed(DemoSeeder::class);
        $this->artisan('genalpha:sync-content');
        Event::forgetCurrent();
        Brand::forget();
    }

    private function hatua(): void
    {
        config(['hatua.install' => 'hatua']);
        Brand::forget();
    }

    public function test_the_hatua_sites_front_page_is_the_product_page_with_the_plans(): void
    {
        $this->hatua();
        $this->get('https://hatua.test/')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Hatua/Home')
            ->has('plans', 4)
            ->where('plans.0.id', 'starter')->where('plans.0.monthly', 0)
            ->where('plans.1.highlight', true)->where('plans.1.monthly', 4000)->where('plans.1.yearly', 40000)
            ->where('plans.3.monthly', null)
            ->where('contact.label', 'okjtech.co.ke')
            ->where('plansNote', config('hatua.plans_note')));
        $this->get('https://hatua.test/hatua')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Hatua/Home'));
    }

    /** DECISIONS 146: nothing on the cards or the page may sell what is not built. */
    public function test_the_plans_do_not_sell_what_is_not_built(): void
    {
        $copy = json_encode([array_column(config('hatua.plans'), 'lines'), config('hatua.plans_note')], JSON_UNESCAPED_UNICODE)
            .file_get_contents(resource_path('js/Pages/Hatua/Home.jsx'))
            .file_get_contents(resource_path('js/Pages/Auth/Signup.jsx'));

        foreach (['Powered by Hatua', 'Several organisations under', 'Single sign-on', 'SMS', 'more participants', 'terms of use'] as $promise) {
            $this->assertStringNotContainsStringIgnoringCase($promise, $copy);
        }
    }

    public function test_the_sales_address_is_used_when_set(): void
    {
        $this->hatua();
        config(['hatua.sales_email' => 'sales@example.org']);
        $this->get('https://hatua.test/')->assertInertia(fn (Assert $p) => $p
            ->where('contact.label', 'sales@example.org')
            ->where('contact.href', 'mailto:sales@example.org?subject=A%20hackathon%20on%20Hatua'));
    }

    public function test_the_genalpha_site_keeps_its_event_home_and_has_no_product_page(): void
    {
        $this->get('https://hatua.test/')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Public/Home'));
        $this->get('https://hatua.test/hatua')->assertNotFound();
    }

    public function test_an_event_link_or_an_organisations_address_still_opens_the_events_home(): void
    {
        $this->hatua();
        $event = Event::query()->firstOrFail();

        // A browser that opened an event's link sees that event's home; the product page is still at /hatua.
        $this->withSession([Event::SESSION_KEY => $event->id])->get('https://hatua.test/')
            ->assertInertia(fn (Assert $p) => $p->component('Public/Home'));
        $this->withSession([Event::SESSION_KEY => $event->id])->get('https://hatua.test/hatua')
            ->assertInertia(fn (Assert $p) => $p->component('Hatua/Home'));

        // An organisation's own address shows its event, never the product page.
        $school = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy']);
        Event::create(['organisation_id' => $school->id, 'slug' => 'innovation-day', 'name' => 'Innovation Day', 'settings' => array_merge($event->settings, ['slug' => 'innovation-day', 'name' => 'Innovation Day'])]);
        Event::forgetCurrent();
        $this->flushSession();
        $this->get('https://sample-academy.hatua.test/')->assertInertia(fn (Assert $p) => $p->component('Public/Home')->where('eventSlug', 'innovation-day'));
    }

    public function test_every_screen_and_photo_the_page_uses_is_there(): void
    {
        $page = file_get_contents(resource_path('js/Pages/Hatua/Home.jsx')).file_get_contents(resource_path('js/Hatua/site.jsx'));
        preg_match_all('/`\$\{SCREENS\}\/([a-z]+)\.webp`/', $page, $screens);
        $this->assertNotEmpty($screens[1]);
        foreach ($screens[1] as $name) {
            $this->assertFileExists(public_path("hatua/screens/$name.webp"));
        }
        preg_match_all("/'(img\\d\\d)'/", $page, $photos);
        foreach (array_unique($photos[1]) as $key) {
            $this->assertFileExists(public_path("images/$key-800.webp"));
            $this->assertFileExists(public_path("images/$key-1600.webp"));
        }
    }
}
