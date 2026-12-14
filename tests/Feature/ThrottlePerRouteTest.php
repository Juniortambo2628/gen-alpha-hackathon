<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** DECISIONS 113: a `throttle:N,M` route counts only its own requests, not every throttled route the user touched. */
class ThrottlePerRouteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    public function test_one_routes_requests_do_not_use_up_anothers_limit(): void
    {
        // Eleven language switches (limit 30) would, in Laravel's shared bucket, block the next sign-up (limit 10).
        for ($i = 0; $i < 11; $i++) {
            $this->post('/language/en')->assertRedirect();
        }
        $this->post('/register', [])->assertStatus(302);
    }

    public function test_a_route_still_stops_at_its_own_limit(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/register', []);
        }
        $this->post('/register', [])->assertStatus(429);
    }

    public function test_signed_in_staff_get_their_own_count_per_route(): void
    {
        $org = User::where('role', 'organiser')->firstOrFail();
        for ($i = 0; $i < 21; $i++) {
            $this->actingAs($org)->post('/admin/families/expected', ['rows' => '']);
        }
        $this->actingAs($org)->post('/admin/families/expected', ['rows' => ''])->assertStatus(429);
        $this->actingAs($org)->post('/admin/families', [])->assertStatus(302);
    }
}
