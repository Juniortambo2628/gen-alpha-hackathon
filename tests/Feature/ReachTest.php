<?php

namespace Tests\Feature;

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
}
