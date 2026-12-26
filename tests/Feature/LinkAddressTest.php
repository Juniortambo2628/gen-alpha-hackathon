<?php

namespace Tests\Feature;

use App\Models\OutboundMessage;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Links in pages and emails point only at our own addresses, whatever a visitor's request says (DECISIONS 133). */
class LinkAddressTest extends TestCase
{
    use RefreshDatabase;

    private const TEEN = ['role' => 'teen', 'first_name' => 'Neema', 'age' => 15, 'county' => 'Nairobi', 'joining_mode' => 'in_person', 'kca_rep' => false,
        'guardian_name' => 'Sample Parent', 'guardian_email' => 'parent@example.org', 'guardian_phone' => '0712345678'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://hatua.test']);
        $this->seed(DemoSeeder::class);
    }

    private function sentLink(): string
    {
        return OutboundMessage::query()->latest('id')->firstOrFail()->body;
    }

    public function test_a_forwarded_host_changes_no_link(): void
    {
        $this->post('https://hatua.test/register', self::TEEN, ['X-Forwarded-Host' => 'evil.example.net', 'X-Forwarded-Port' => '8443'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('https://hatua.test/consent/', $this->sentLink());
        $this->assertStringNotContainsString('evil', $this->sentLink());
    }

    public function test_an_unknown_host_gets_links_to_the_sites_own_address(): void
    {
        $this->post('https://evil.example.net/register', self::TEEN)->assertRedirect('https://hatua.test/register/sent');
        $this->assertStringContainsString('https://hatua.test/consent/', $this->sentLink());

        $this->get('https://evil.example.net/school?x=1')->assertRedirect('https://hatua.test/school?x=1');
        // The next request on a known address is not affected.
        $this->get('https://hatua.test/school')->assertOk();
    }
}
