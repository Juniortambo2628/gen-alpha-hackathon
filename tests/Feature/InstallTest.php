<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Support\Brand;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * One codebase, two sites (DECISIONS 123): HATUA_INSTALL=hatua is hatua.okjtech.co.ke, in Hatua's look with none of
 * Toto Tech Fest's partners, wording or watermark; the default is genalpha.okjtech.co.ke, exactly as before.
 */
class InstallTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->artisan('genalpha:sync-content');
        Brand::forget();
    }

    public function test_the_genalpha_site_is_unchanged_by_default(): void
    {
        $this->assertSame('genalpha', config('hatua.install'));
        $this->get('/')->assertOk()
            ->assertSee('href="/brand/favicon.png"', false)
            ->assertDontSee('<style>:root', false)
            ->assertInertia(fn ($p) => $p->where('brand.logo', '/brand/toto-tech-fest-blue.png')
                ->where('brand.logoAlt', 'Toto Tech Fest')
                ->where('org.own', true)->has('org.partners', 4));
        $this->get('/manifest.webmanifest')->assertJsonPath('icons.0.src', '/icons/icon-192.png');
    }

    public function test_the_hatua_site_shows_hatuas_logo_and_colours_and_none_of_the_festivals(): void
    {
        config(['hatua.install' => 'hatua']);
        Brand::forget();

        $this->get('/')->assertOk()
            ->assertSee('href="/brand/hatua-favicon.png"', false)
            ->assertSee('<style>:root', false)
            ->assertInertia(fn ($p) => $p->where('brand.logo', '/brand/hatua-logo.png')
                ->where('brand.logoDark', '/brand/hatua-logo-white.png')->where('brand.logoAlt', 'Hatua')
                ->where('brand.custom', false)
                // No partners, no "/ALTF" wording and no TOTO watermark: those are the festival's.
                ->where('org.own', false)->has('org.partners', 0));
        $this->get('/manifest.webmanifest')->assertJsonPath('icons.0.src', '/brand/hatua-favicon.png');
        foreach (['hatua-logo.png', 'hatua-logo-white.png', 'hatua-favicon.png'] as $file) {
            $this->assertFileExists(public_path("brand/$file"));
        }
    }

    public function test_the_hatua_sites_own_colours_pass_the_contrast_checks(): void
    {
        $hatua = config('hatua.brands.hatua');
        $this->assertSame([], Brand::problems($hatua['ink'], $hatua['accent']));
    }

    public function test_an_organisation_on_the_hatua_site_still_sets_its_own_brand(): void
    {
        config(['hatua.install' => 'hatua']);
        $org = Event::current()->organisation;
        $org->forceFill(['brand' => ['ink' => '#1B4332', 'accent' => '#2D6A4F']])->save();
        Brand::forget();

        $this->get('/')->assertInertia(fn ($p) => $p->where('brand.ink', '#1B4332')->where('brand.custom', true)
            ->where('brand.logo', '/brand/hatua-logo.png'));
    }
}
