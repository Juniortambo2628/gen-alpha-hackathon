<?php

namespace Tests\Feature;

use App\Http\Middleware\ThrottlePerRoute;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** What pages may load, and what is written down when one asks for more (DECISIONS 147). */
class ContentPolicyTest extends TestCase
{
    use RefreshDatabase;

    private const REPORT_ONLY = 'Content-Security-Policy-Report-Only';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function report(array $report): void
    {
        $this->call('POST', '/csp-report', server: ['CONTENT_TYPE' => 'application/csp-report'], content: json_encode(['csp-report' => $report]))
            ->assertNoContent();
    }

    public function test_every_page_has_its_own_nonce_and_only_reports_by_default(): void
    {
        $nonces = [];
        foreach (['/login', '/privacy'] as $page) {
            $response = $this->get($page)->assertOk()->assertHeaderMissing('Content-Security-Policy');
            $policy = $response->headers->get(self::REPORT_ONLY);
            $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9]{40})';/", $policy);
            preg_match("/'nonce-([A-Za-z0-9]+)'/", $policy, $m);
            // The page's own inline script carries it, or it would not run.
            $this->assertStringContainsString('<script nonce="'.$m[1].'">', $response->getContent());
            $nonces[] = $m[1];
        }
        $this->assertNotSame($nonces[0], $nonces[1]);
    }

    public function test_it_can_be_enforced_or_turned_off(): void
    {
        config(['genalpha.csp' => 'enforce']);
        $this->get('/login')->assertHeader('Content-Security-Policy')->assertHeaderMissing(self::REPORT_ONLY);
        config(['genalpha.csp' => 'off']);
        $this->get('/login')->assertOk()->assertHeaderMissing('Content-Security-Policy')->assertHeaderMissing(self::REPORT_ONLY);
    }

    public function test_a_report_is_written_once_and_never_with_a_secret_address(): void
    {
        Log::spy();
        $report = [
            'document-uri' => 'https://site.test/consent/a-secret-token?x=private', 'effective-directive' => 'script-src-elem',
            'blocked-uri' => 'https://bad.example/x.js?who=private',
        ];
        $this->report($report);
        $this->report($report);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message, $line) => $line === [
            'rule' => 'script-src-elem', 'blocked' => 'bad.example', 'page' => '/consent',
        ]);
    }

    public function test_browser_extensions_and_rubbish_are_not_written(): void
    {
        Log::spy();
        $this->report(['document-uri' => 'https://site.test/', 'effective-directive' => 'script-src', 'blocked-uri' => 'chrome-extension://abc/x.js']);
        $this->report(['document-uri' => 'https://site.test/', 'effective-directive' => 'script-src', 'blocked-uri' => 'inline', 'source-file' => 'moz-extension://abc']);
        $this->call('POST', '/csp-report', content: 'not json')->assertNoContent();
        $this->call('POST', '/csp-report', content: '{"csp-report":"x"}')->assertNoContent();

        Log::shouldNotHaveReceived('warning');
    }

    public function test_one_day_writes_at_most_fifty_lines(): void
    {
        Log::spy();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->withoutMiddleware(ThrottlePerRoute::class);
        foreach (range(1, 60) as $i) {
            $this->report(['document-uri' => 'https://site.test/', 'effective-directive' => 'img-src', 'blocked-uri' => "https://h$i.example/"]);
        }
        Log::shouldHaveReceived('warning')->times(50);
    }
}
