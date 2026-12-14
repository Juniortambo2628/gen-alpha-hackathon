<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guardian;
use App\Models\Kiosk;
use App\Models\Registration;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    public function test_reset_refuses_while_demo_seeding_is_on(): void
    {
        config(['genalpha.seed_demo_data' => true]);
        $this->artisan('genalpha:reset-registrations --force')->assertExitCode(1);
        $this->assertGreaterThan(0, Registration::count());
    }

    public function test_reset_needs_the_word_reset(): void
    {
        config(['genalpha.seed_demo_data' => false]);
        $this->artisan('genalpha:reset-registrations')->expectsQuestion('This deletes all of the above for good. Type RESET to go ahead', 'no')->assertExitCode(1);
        $this->assertGreaterThan(0, Registration::count());
    }

    public function test_reset_clears_everything_but_staff_logins(): void
    {
        config(['genalpha.seed_demo_data' => false]);
        Kiosk::make(Event::current(), 'Door 1', null);
        $this->artisan('genalpha:reset-registrations')->expectsQuestion('This deletes all of the above for good. Type RESET to go ahead', 'RESET')->assertExitCode(0);
        $this->assertSame(0, Registration::count());
        $this->assertSame(0, Guardian::count());
        $this->assertSame(0, Team::count());
        $this->assertSame(0, Kiosk::count());
        $this->assertSame(0, User::where('email', 'like', 'sample.judge%')->count());
        $this->assertNotNull(User::where('email', 'organiser@genalpha.okjtech.co.ke')->first());

        $this->post('/register', [
            'role' => 'teen', 'first_name' => 'Zawadi', 'age' => '14', 'county' => 'Nairobi', 'joining_mode' => 'in_person',
            'kca_rep' => '0', 'guardian_name' => 'A Parent', 'guardian_email' => 'parent@example.org', 'guardian_phone' => '0712345678',
        ])->assertRedirect();
        $this->assertSame('T-0001', Registration::first()->code);

        // Seeding stays off, so the deploy seeder adds no sample data.
        $this->seed(DemoSeeder::class);
        $this->assertSame(1, Registration::count());
    }

    public function test_staff_command_creates_a_login(): void
    {
        $this->artisan('genalpha:staff lead@example.org safeguarding_lead "Asha Lead"')->assertExitCode(0);
        $u = User::where('email', 'lead@example.org')->first();
        $this->assertSame('safeguarding_lead', $u->role);
        $this->assertSame('Asha Lead', $u->name);
        $this->artisan('genalpha:staff x@example.org admin')->assertExitCode(1);
    }
}
