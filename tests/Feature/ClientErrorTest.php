<?php

namespace Tests\Feature;

use App\Http\Controllers\ClientErrorController;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/** Errors in a visitor's browser, and the pages that never report one (DECISIONS 155). */
class ClientErrorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    public function test_a_staff_pages_error_is_kept_with_an_account_number_and_no_email_or_link(): void
    {
        $user = User::firstOrFail();
        $channel = Mockery::mock();
        $channel->shouldReceive('warning')->once()->withArgs(fn ($message, $context) => $context['page'] === '/admin/teams'
            && $context['user_id'] === $user->id
            && ! preg_match('/private|wanjiku/', $message.json_encode($context)));
        Log::shouldReceive('channel')->with('okjt_client')->andReturn($channel);

        $this->actingAs($user)->postJson('/client-errors', [
            'message' => 'Nothing for wanjiku@example.com at https://site.test/x?key=private',
            'page' => 'https://site.test/admin/teams?q=private',
        ])->assertNoContent();
    }

    public function test_the_front_page_reports_too(): void
    {
        Log::shouldReceive('channel')->once()->with('okjt_client')->andReturn(Mockery::mock(['warning' => null]));
        $this->postJson('/client-errors', ['message' => 'boom', 'page' => 'https://site.test/'])->assertNoContent();
    }

    public function test_nothing_is_kept_from_childrens_pages_or_with_a_secret_address(): void
    {
        Log::shouldReceive('channel')->never();

        foreach (['consent/a-secret', 'pass/a-secret/vote', 'family', 'school', 'participant', 'register', 'kiosk', 'join', 'team', 'wall/a-secret', 'staff/welcome/a-secret', 'a-new-page'] as $page) {
            $this->postJson('/client-errors', ['message' => 'boom', 'page' => "https://site.test/$page"])->assertNoContent();
        }
        $this->postJson('/client-errors', ['message' => 'boom'])->assertNoContent();
        $this->postJson('/client-errors', ['message' => 'boom', 'page' => ['x']])->assertNoContent();
        $this->postJson('/client-errors', [
            'message' => 'Failed to load img: https://site.test/pass/a-secret/qr.svg',
            'page' => 'https://site.test/admin/check-in',
        ])->assertNoContent();
    }

    public function test_the_browser_and_the_server_name_the_same_pages(): void
    {
        preg_match('/PAGES = (\[.*?\]);/s', file_get_contents(resource_path('js/errorReports.js')), $m);
        $this->assertSame(ClientErrorController::PAGES, json_decode(str_replace("'", '"', $m[1])));
    }
}
