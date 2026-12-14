<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Brand;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** White label, stage 1 (ROADMAP-V5 B2, DECISIONS 121): each organisation's colours, logos and tab icon. */
class BrandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Storage::fake('local');
        Brand::forget();
    }

    private function as(string $role)
    {
        $user = User::withRole($role)->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->actingAs($user);
    }

    private function org(): Organisation
    {
        return Event::current()->organisation->fresh();
    }

    public function test_an_organisation_that_set_nothing_looks_as_before(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="icon" type="image/png" href="/brand/favicon.png">', $html);
        $this->assertStringContainsString('<meta name="theme-color" content="#0563C0">', $html);
        $this->assertStringNotContainsString('--color-ink:', $html, 'Our colours are in the stylesheet already');
        $this->get('/')->assertInertia(fn ($p) => $p->where('brand.logo', '/brand/toto-tech-fest-blue.png')
            ->where('brand.logoDark', '/brand/toto-tech-fest.png')->where('brand.logoAlt', 'Toto Tech Fest')->missing('brand.css'));
        $this->assertSame([], Brand::problems(Brand::STYLESHEET['ink'], Brand::STYLESHEET['accent']), 'Our own colours pass');
    }

    public function test_an_organiser_sets_colours_and_every_page_uses_them(): void
    {
        $this->as('organiser')->get('/admin/branding')->assertOk()->assertInertia(fn ($p) => $p->component('Admin/Branding'));
        $this->as('organiser')->post('/admin/branding', ['name' => 'Sample Academy', 'ink' => '#1b4332', 'accent' => '#2D6A4F'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame(['ink' => '#1B4332', 'accent' => '#2D6A4F'], $this->org()->brand);
        $this->assertSame('Sample Academy', $this->org()->name);
        Brand::forget();
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('<style>:root{--color-ink:#1B4332;', $html);
        $this->assertStringContainsString('--color-tint:', $html);
        $this->assertStringContainsString('<meta name="theme-color" content="#2D6A4F">', $html);
        $this->assertSame('#1B4332', $this->get('/manifest.webmanifest')->json('theme_color'));

        // Another organisation's event keeps its own look.
        $other = Event::create(['organisation_id' => Organisation::create(['name' => 'Other', 'slug' => 'other'])->id, 'slug' => 'other-day', 'name' => 'Other Day',
            'settings' => Event::current()->settings]);
        Brand::forget();
        $html = $this->withSession([Event::SESSION_KEY => $other->id])->get('/')->getContent();
        $this->assertStringNotContainsString('--color-ink:', $html);
    }

    public function test_colours_people_could_not_read_are_refused(): void
    {
        $this->assertNotEmpty(Brand::problems('#0A2B5C', '#FFD700'), 'Gold links on white are unreadable');
        $this->as('organiser')->post('/admin/branding', ['name' => 'Lawyers Hub', 'ink' => '#0A2B5C', 'accent' => '#FFD700'])
            ->assertSessionHasErrors('colours');
        $message = session('errors')->first('colours');
        $this->assertStringStartsWith('Some text would be hard to read. Links in the accent colour on white: contrast 1.4 to 1, needs 4.5.', $message);
        $this->assertStringContainsString('The gold headline word on the accent colour (large text): contrast 1.2 to 1, needs 3.0', $message);
        $this->as('organiser')->post('/admin/branding', ['name' => 'Lawyers Hub', 'ink' => 'navy'])->assertSessionHasErrors('ink');
        $this->assertNull($this->org()->brand);
    }

    public function test_logos_and_the_tab_icon_are_uploaded_served_and_taken_back(): void
    {
        $this->as('organiser')->post('/admin/branding', [
            'name' => 'Lawyers Hub',
            'logo' => UploadedFile::fake()->image('logo.png', 600, 150),
            'favicon' => UploadedFile::fake()->image('icon.png', 256, 256),
        ])->assertSessionHasNoErrors();

        $brand = $this->org()->brand;
        $this->assertMatchesRegularExpression('/^logo-[a-f0-9]{16}\.png$/', $brand['logo']);
        Storage::disk('local')->assertExists("brand/{$this->org()->id}/{$brand['logo']}");
        Brand::forget();
        $this->get('/')->assertInertia(fn ($p) => $p->where('brand.logo', "/brand-files/lawyers-hub/{$brand['logo']}")
            ->where('brand.logoDark', "/brand-files/lawyers-hub/{$brand['logo']}")->where('brand.logoDarkPlate', true)
            ->where('brand.logoAlt', 'Lawyers Hub'));
        $this->assertStringContainsString("href=\"/brand-files/lawyers-hub/{$brand['favicon']}\"", $this->get('/')->getContent());
        $this->get("/brand-files/lawyers-hub/{$brand['logo']}")->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
        $this->assertSame([['src' => "/brand-files/lawyers-hub/{$brand['favicon']}", 'sizes' => 'any', 'type' => 'image/png']], $this->get('/manifest.webmanifest')->json('icons'));

        // A name that is not this organisation's file is not found.
        $this->get('/brand-files/lawyers-hub/logo-0000000000000000.png')->assertNotFound();

        $this->as('organiser')->post('/admin/branding', ['name' => 'Lawyers Hub', 'clear' => ['logo']])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing("brand/{$this->org()->id}/{$brand['logo']}");
        $this->assertSame(['favicon'], array_keys($this->org()->brand));
        Brand::forget();
        $this->get('/')->assertInertia(fn ($p) => $p->where('brand.logo', '/brand/toto-tech-fest-blue.png'));
    }

    public function test_only_images_of_the_right_shape_are_taken(): void
    {
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->as('organiser')->post('/admin/branding', ['name' => 'Lawyers Hub', 'logo' => $svg])->assertSessionHasErrors('logo');
        $this->as('organiser')->post('/admin/branding', ['name' => 'Lawyers Hub', 'favicon' => UploadedFile::fake()->image('wide.png', 200, 100)])
            ->assertSessionHasErrors(['favicon' => 'The tab icon must be a square PNG, 32 to 1024 pixels wide.']);
        $this->assertNull($this->org()->brand);
    }

    public function test_judges_and_mentors_cannot_change_the_branding(): void
    {
        foreach (['judge', 'mentor'] as $role) {
            $this->as($role)->get('/admin/branding')->assertForbidden();
            $this->as($role)->post('/admin/branding', ['name' => 'Taken', 'ink' => '#000000'])->assertForbidden();
        }
        $this->assertSame('Lawyers Hub', $this->org()->name);
    }
}
