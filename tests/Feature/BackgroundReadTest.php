<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Pages ask for small updates in the background (the bell, team screens). Such a request must not undo what the
 * same person saved while it was on its way (DECISIONS 149).
 */
class BackgroundReadTest extends TestCase
{
    use RefreshDatabase;

    private string $id = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database']);
        Route::middleware('web')->group(function () {
            Route::get('/_test/start', function (Request $request) {
                $request->session()->put('team_device', 'none');

                return 'ok';
            });
            Route::get('/_test/poll', function (Request $request) {
                // Another request of the same person finishes first.
                $handler = $request->session()->getHandler();
                $data = $request->session()->all();
                $data['team_device'] = 'saved meanwhile';
                $handler->write($request->session()->getId(), serialize($data));
                DB::table('sessions')->update(['last_activity' => time() - 3600]);

                return ['ok' => true];
            });
            Route::get('/_test/signed-out', function (Request $request) {
                $request->session()->getHandler()->destroy($request->session()->getId());

                return ['ok' => true];
            });
            Route::get('/_test/challenge', function (Request $request) {
                $request->session()->put('challenge', 'abc');

                return ['ok' => true];
            });
        });
        $response = $this->actingAs(User::factory()->create())->get('/_test/start')->assertOk();
        $this->id = $response->getCookie(config('session.cookie'))->getValue();
        $this->withCredentials()->withCookie(config('session.cookie'), $this->id);
    }

    private function saved(): array
    {
        $this->app['session']->forgetDrivers();
        $row = DB::table('sessions')->where('id', $this->id)->first();

        return $row ? unserialize(base64_decode($row->payload)) : [];
    }

    public function test_a_background_read_does_not_undo_a_save_made_meanwhile(): void
    {
        $this->assertSame('none', $this->saved()['team_device']);
        $this->getJson('/_test/poll')->assertOk()->assertCookie(config('session.cookie'));
        $this->assertSame('saved meanwhile', $this->saved()['team_device']);
        // It still counts as being there: a screen that only polls stays signed in.
        $this->assertGreaterThan(time() - 60, DB::table('sessions')->where('id', $this->id)->value('last_activity'));
    }

    public function test_the_app_manifest_leaves_a_message_for_the_next_page(): void
    {
        $data = $this->saved();
        $data['success'] = 'Saved.';
        $data['_flash'] = ['old' => [], 'new' => ['success']];
        DB::table('sessions')->where('id', $this->id)->update(['payload' => base64_encode(serialize($data))]);

        $this->get('/manifest.webmanifest', ['Sec-Fetch-Mode' => 'cors', 'Sec-Fetch-Dest' => 'manifest'])->assertOk();
        $this->assertSame(['success'], $this->saved()['_flash']['new']);

        // Going to a page is what uses it up.
        $this->get('/_test/start', ['Sec-Fetch-Mode' => 'navigate'])->assertOk();
        $this->assertSame([], $this->saved()['_flash']['new']);
    }

    public function test_it_does_not_bring_back_a_session_that_was_signed_out(): void
    {
        $this->getJson('/_test/signed-out')->assertOk()->assertCookieMissing(config('session.cookie'));
        $this->assertSame([], $this->saved());
    }

    public function test_a_read_that_keeps_something_is_still_saved(): void
    {
        $this->getJson('/_test/challenge')->assertOk();
        $this->assertSame('abc', $this->saved()['challenge']);
    }
}
