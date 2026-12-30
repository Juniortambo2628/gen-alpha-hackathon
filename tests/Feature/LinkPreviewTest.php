<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organisation;
use App\Support\Brand;
use App\Support\LinkPreview;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** What a shared link shows in WhatsApp and the like (DECISIONS 154). */
class LinkPreviewTest extends TestCase
{
    use RefreshDatabase;

    private const WHATSAPP = 'WhatsApp/2.23.20.0';

    private Event $home;

    private Event $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->artisan('genalpha:sync-content');
        $this->home = Event::current();
        $school = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy', 'plan' => 'school']);
        $settings = array_merge($this->home->settings, ['slug' => 'innovation-day', 'name' => 'Innovation Day', 'date' => '2099-03-04', 'date_label' => 'Wednesday 4 March 2099']);
        $this->other = Event::create(['organisation_id' => $school->id, 'slug' => 'innovation-day', 'name' => 'Innovation Day', 'settings' => $settings]);
        Event::forgetCurrent();
        Brand::forget();
    }

    /** @return array<string, string> the page's title and its named meta tags, each of which may be there once */
    private function tags(TestResponse $response): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$response->getContent());
        $this->assertSame(1, $dom->getElementsByTagName('title')->length);
        $out = ['title' => $dom->getElementsByTagName('title')->item(0)->textContent];
        foreach ($dom->getElementsByTagName('meta') as $meta) {
            if ($name = $meta->getAttribute('property') ?: $meta->getAttribute('name')) {
                $this->assertArrayNotHasKey($name, $out, "{$name} is written once");
                $out[$name] = $meta->getAttribute('content');
            }
        }

        return $out;
    }

    private function asWhatsApp(string $url): TestResponse
    {
        $this->flushSession();
        Event::forgetCurrent();

        return $this->withHeader('User-Agent', self::WHATSAPP)->get($url);
    }

    public function test_each_public_page_says_what_it_is(): void
    {
        $name = $this->home->setting('name');
        $titles = ['/how-it-works' => 'How it works', '/parents' => 'For parents', '/privacy' => 'Privacy policy', '/ideas' => 'What happened to our ideas'];
        foreach ($titles as $path => $title) {
            $response = $this->get($path)->assertOk();
            $tags = $this->tags($response);
            $this->assertSame("{$title} · {$name}", $tags['og:title'], $path);
            $this->assertSame($tags['title'], $tags['og:title'], $path);
            $this->assertSame(url("/e/{$this->home->slug}{$path}"), $tags['og:url'], $path);
            $this->assertNotSame('', $tags['og:description'], $path);
        }
        $home = $this->tags($this->get('/'));
        $this->assertSame("{$name} · {$this->home->setting('date_label')}", $home['og:title']);
        $this->assertStringStartsWith("{$name} is a three-hour challenge", $home['og:description']);
        $this->assertSame(url('/share/toto-tech-fest.jpg'), $home['og:image']);
    }

    public function test_an_events_link_shows_that_event_to_an_app_that_keeps_no_cookies(): void
    {
        $tags = $this->tags($this->asWhatsApp('/e/innovation-day')->assertOk());
        $this->assertSame('Innovation Day · Wednesday 4 March 2099', $tags['og:title']);
        $this->assertStringContainsString('Innovation Day is a challenge run by Sample Academy', $tags['og:description']);
        $this->assertSame(url('/e/innovation-day'), $tags['og:url']);

        $this->assertSame('For parents · Innovation Day', $this->tags($this->asWhatsApp('/e/innovation-day/parents?ref=poster')->assertOk())['og:title']);

        // The address that preview gives is the one that shows the same again.
        $this->assertSame($tags, $this->tags($this->asWhatsApp($tags['og:url'])->assertOk()));
    }

    public function test_a_person_is_still_sent_on_to_the_page(): void
    {
        $phone = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36';
        foreach ([$phone, $phone.' [FB_IAB/FB4A;FBAV/490.0.0;]', $phone.' Instagram 360.0', $phone.' [Pinterest/Android]'] as $agent) {
            $this->withHeader('User-Agent', $agent)->get('/e/innovation-day/parents')->assertRedirect('/parents');
        }
    }

    public function test_a_draft_says_nothing(): void
    {
        $this->other->forceFill(['status' => Event::DRAFT])->save();
        $this->asWhatsApp('/e/innovation-day')->assertNotFound()->assertDontSee('Innovation Day');
    }

    #[DataProvider('secretPages')]
    public function test_a_page_with_a_secret_address_gives_only_the_events_name_and_day(string $path): void
    {
        $tags = $this->tags($this->asWhatsApp("/e/innovation-day/{$path}")->assertOk());
        $this->assertSame('Innovation Day · Wednesday 4 March 2099', $tags['og:title']);
        $this->assertStringStartsWith('Wednesday 4 March 2099', $tags['og:description']);
        $this->assertArrayNotHasKey('og:url', $tags);
        $this->assertStringNotContainsString('secret-token', implode(' ', $tags));
    }

    public static function secretPages(): array
    {
        return [['consent/secret-token'], ['pass/secret-token'], ['wall/secret-token'], ['admin'], ['family']];
    }

    public function test_the_page_behind_a_secret_address_does_not_give_it_away_either(): void
    {
        $response = $this->get('/consent/secret-token');
        $head = Str($response->getContent())->before('</head>')->toString();
        $this->assertStringContainsString('og:title', $head);
        $this->assertStringNotContainsString('secret-token', $head);
        $this->assertStringNotContainsString('og:url', $head);
    }

    public function test_ideas_are_not_announced_before_they_are_published(): void
    {
        $this->assertStringNotContainsString("teams' ideas", $this->tags($this->get('/ideas'))['og:description']);
    }

    public function test_an_organisations_own_logo_is_its_picture(): void
    {
        $this->other->organisation->update(['brand' => ['logo' => 'logo-abc.png']]);
        Brand::forget();
        $tags = $this->tags($this->asWhatsApp('/e/innovation-day'));
        $this->assertStringEndsWith('/brand-files/sample-academy/logo-abc.png', $tags['og:image']);
        $this->assertSame('summary', $tags['twitter:card']);
        $this->assertArrayNotHasKey('og:image:width', $tags);
    }

    public function test_hatuas_own_page_and_its_sign_in(): void
    {
        config(['hatua.install' => 'hatua', 'hatua.base_domain' => 'hatua.test', 'app.url' => 'https://hatua.test']);
        Brand::forget();
        $tags = $this->tags($this->get('https://hatua.test/')->assertOk());
        $this->assertSame(LinkPreview::HATUA['title'], $tags['og:title']);
        $this->assertSame(LinkPreview::HATUA['description'], $tags['og:description']);
        $this->assertSame('https://hatua.test/share/hatua.jpg', $tags['og:image']);
        $this->assertSame('Hatua', $this->tags($this->get('https://hatua.test/login')->assertOk())['og:title']);

        $this->assertStringContainsString(LinkPreview::HATUA['title'], file_get_contents(resource_path('js/Hatua/title.js')));
        $this->assertStringContainsString(LinkPreview::HATUA['description'], file_get_contents(resource_path('js/Hatua/site.jsx')));
    }

    public function test_the_pictures_are_there_in_the_size_the_page_says(): void
    {
        foreach (['hatua', 'toto-tech-fest'] as $name) {
            $file = public_path("share/{$name}.jpg");
            $this->assertSame([1200, 630, IMAGETYPE_JPEG], array_slice(getimagesize($file), 0, 3));
            $this->assertLessThan(300 * 1024, filesize($file));
        }
    }
}
