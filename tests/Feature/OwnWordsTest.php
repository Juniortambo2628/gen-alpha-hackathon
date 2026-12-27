<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Household;
use App\Models\Organisation;
use App\Models\OutboundMessage;
use App\Models\User;
use App\Services\EventBuilder;
use App\Services\EventTemplates;
use App\Services\FamilyRegistrar;
use App\Services\HandoverReport;
use App\Support\OrgProfile;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/**
 * An organisation's event speaks for itself (DECISIONS 143): every page there is, taken from the route list, is opened
 * as another organisation and searched for the festival's name, its partners, its programme and its law.
 */
class OwnWordsTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = 'toto ?tech|tototech|toto ?tank|gen ?alpha|lawyers ?hub|africa ?law ?tech|\baltf\b|sarit|cherengani|children services|moringa|online safety bill|childline|unesco|dakar';

    /** Where the old names are right: the template and deck called that, and the site's own default logo and sender. */
    private const RIGHT = [
        '"genalpha":{"label"', 'GenAlpha: law and AI for teens', 'Protect: the Online Safety Bill in plain words',
        '"logoAlt":"Toto Tech Fest"', '"alt":"Toto Tech Fest"', '"email_name":"Toto Tech Fest Hackathon"',
    ];

    private Event $theirs;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $org = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy', 'plan' => 'network']);
        $this->theirs = $this->event($org, 'school_day');
        $this->user = User::factory()->create(['name' => 'Their Lead', 'email_verified_at' => now(), 'role' => null]);
        $this->user->giveRole('organiser', $this->theirs);
        $this->user->giveRole('safeguarding_lead', $this->theirs);
    }

    private function event(Organisation $org, string $template, string $partOf = '', string $slug = 'innovation-day'): Event
    {
        $event = EventBuilder::create($org, [
            'name' => 'Innovation Day', 'slug' => $slug, 'date' => now()->addMonth()->toDateString(), 'start_time' => '09:00', 'end_time' => '15:00',
            'online' => false, 'venue' => 'Main hall, Sample Academy', 'part_of' => $partOf, 'audience' => 'school', 'participants' => 60, 'teams' => 8,
            'contact_email' => 'events@sample.ac.ke', 'contact_phone' => '',
        ], EventTemplates::settings($template));
        $event->forceFill(['status' => Event::PUBLISHED])->save();

        return $event;
    }

    private function open(string $uri): TestResponse
    {
        Event::forgetCurrent();

        return $this->actingAs($this->user->fresh())
            ->withSession([Event::SESSION_KEY => $this->theirs->id, 'auth.password_confirmed_at' => time(), 'auth.strong' => true])->get('/'.$uri);
    }

    private function assertOwnWords(string $text, string $where): void
    {
        $text = str_replace(self::RIGHT, '', $text);
        preg_match_all('/.{0,60}(?:'.self::OLD.').{0,40}/iu', $text, $m);
        $this->assertSame([], $m[0], $where);
    }

    public function test_no_page_or_download_of_another_organisations_event_names_the_festival(): void
    {
        config(['genalpha.public_signup' => true]);
        $read = $downloads = 0;
        foreach (Route::getRoutes() as $route) {
            // Not a page of an event: the health ping and the framework's own addresses.
            if (! in_array('GET', $route->methods(), true) || str_contains($route->uri(), '{') || $route->uri() === 'up' || str_starts_with($route->uri(), '_')) {
                continue;
            }
            $response = $this->open($route->uri());
            $this->assertLessThan(500, $response->getStatusCode(), $route->uri());
            $this->assertOwnWords((string) $response->headers->get('content-disposition'), $route->uri().' file name');
            $downloads += $response->headers->has('content-disposition') ? 1 : 0;
            $body = $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : (string) $response->getContent();
            if (! str_starts_with($body, '%PDF') && ! str_starts_with($body, 'PK')) {
                $this->assertOwnWords(stripslashes(html_entity_decode($body)), $route->uri());
            }
            $read += $response->getStatusCode() === 200 ? 1 : 0;
        }
        $this->assertGreaterThan(45, $read, 'Most pages must open, or this proves nothing');
        $this->assertGreaterThan(5, $downloads);
    }

    public function test_it_holds_for_every_template_and_language(): void
    {
        $org = $this->theirs->organisation;
        foreach (['genalpha', ...array_keys(config('templates'))] as $i => $template) {
            $this->theirs = $this->event($org, $template, 'Science Week', "t$i");
            $this->user->giveRole('organiser', $this->theirs);
            $this->theirs->applyOverrides(['kiswahili' => true, 'french' => true]);
            foreach (['en', 'sw', 'fr'] as $locale) {
                foreach (['', 'how-it-works', 'parents', 'register', 'privacy', 'ideas'] as $page) {
                    if ($template === 'genalpha' && $page === 'parents') {
                        continue; // its ticket note is the template's until the organiser words their own
                    }
                    $props = $this->withCookie('locale', $locale)->withSession(['locale' => $locale])->open($page)->viewData('page')['props'];
                    unset($props['event']['ticket_note'], $props['event']['ticket_url']);
                    $this->assertSame($locale, $props['locale']);
                    $this->assertOwnWords(json_encode($props, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "$template $locale /$page");
                }
            }
            $this->assertSame('Science Week', $this->theirs->fresh()->setting('festival_long'));
        }
    }

    public function test_the_reports_and_emails_use_the_organisations_name(): void
    {
        Event::use($this->theirs);
        $report = new HandoverReport;
        $data = ['event' => $this->theirs->publicFacts(), 'logos' => OrgProfile::pdfLogos(), 'own' => false, 'organisation' => 'Sample Academy'];
        $certificate = view('pdf.certificate', $data + ['code' => 'T-0001', 'firstName' => 'Sam', 'teamLabel' => null, 'badges' => []])->render();
        $this->assertStringContainsString('Sample Academy', $certificate);
        $this->assertOwnWords($certificate, 'certificate');
        $this->assertOwnWords(view('pdf.handover', $data + $report->data())->render(), 'hand-over report');
        $path = $report->zip();
        $zip = new \ZipArchive;
        $zip->open($path);
        $this->assertOwnWords((string) $zip->getFromName('README.txt'), 'export README');
        $zip->close();
        File::delete($path);

        $household = Household::create(['event_id' => $this->theirs->id, 'parent_first_name' => 'Example', 'parent_last_name' => 'Parent', 'parent_phone' => '+254700000001',
            'parent_email' => 'parent@example.com', 'relationship' => 'mother', 'residence' => 'Nakuru', 'emergency_name' => 'Example', 'emergency_phone' => '+254700000002',
            'parent_accompanies' => true, 'media_consent' => 'opt_out', 'signed_name' => 'Example Parent', 'signed_on' => now()->toDateString(), 'participation_ack' => true, 'safeguarding_ack' => true, 'privacy_ack' => true, 'source' => 'public']);
        (new \ReflectionMethod(FamilyRegistrar::class, 'confirm'))->invoke(app(FamilyRegistrar::class), $household);
        $body = OutboundMessage::query()->latest('id')->first()->body;
        $this->assertStringContainsString('registered for Innovation Day.', $body);
        $this->assertOwnWords($body, 'family email');
    }

    public function test_the_festivals_own_pages_read_as_before(): void
    {
        $this->get('/')->assertInertia(fn ($p) => $p->where('content.title', 'The law is about you. *Rewrite it.*')->has('content.ideas', 3)
            ->where('common.footer_about', 'Toto Tech Fest, Day 1 of the Africa Law Tech Festival 2026. With the State Department for Children Services.'));
        $this->get('/how-it-works')->assertInertia(fn ($p) => $p->where('content.judges.0.term', 'Alignment')->where('challenge', null));
        $this->assertSame('tototechfest-check-in-sheet.pdf', Event::current()->fileName('check-in-sheet.pdf'));
        $this->assertSame('innovation-day-check-in-sheet.pdf', $this->theirs->fileName('check-in-sheet.pdf'));
    }

    public function test_the_general_copy_only_replaces_lines_that_exist_in_every_language(): void
    {
        $english = require database_path('content/general.php');
        $site = require database_path('content/site.php');
        foreach ($english as $page => $fields) {
            foreach (array_keys($fields) as $field) {
                $this->assertTrue(Arr::has($site[$page], $field), "$page.$field is not in site.php");
            }
        }
        foreach (['sw', 'fr'] as $locale) {
            $theirs = require database_path("content/general.$locale.php");
            $this->assertSame(array_map('array_keys', $english), array_map('array_keys', $theirs), $locale);
            foreach ($english as $page => $fields) {
                foreach ($fields as $field => $value) {
                    $this->assertSame(is_array($value) ? count($value) : '', is_array($theirs[$page][$field]) ? count($theirs[$page][$field]) : '', "$locale $page.$field");
                }
            }
        }
    }
}
