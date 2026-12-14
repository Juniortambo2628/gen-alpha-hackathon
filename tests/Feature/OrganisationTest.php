<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organisation;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Tenancy, stage 1 (ROADMAP-V5 B1, DECISIONS 117): organisations own events, and the single-event site is unchanged. */
class OrganisationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_event_belongs_to_the_installs_organisation(): void
    {
        $this->seed(DemoSeeder::class);
        $event = Event::current();
        $this->assertNotNull($event->organisation_id);
        $this->assertSame(config('hatua.organisation.slug'), $event->organisation->slug);
        $this->assertSame(config('hatua.organisation.name'), $event->organisation->name);
        $this->assertTrue($event->organisation->events->contains($event));
        $this->assertSame(1, Organisation::count());
    }

    public function test_the_site_works_as_before(): void
    {
        $this->seed(DemoSeeder::class);
        $this->get('/')->assertOk();
        $this->get('/school')->assertOk();
    }

    public function test_the_default_organisation_is_made_once(): void
    {
        $a = Organisation::default();
        $b = Organisation::default();
        $this->assertTrue($a->is($b));
        $this->assertSame(1, Organisation::count());
    }

    public function test_an_event_made_for_another_organisation_stays_there(): void
    {
        $this->seed(DemoSeeder::class);
        $school = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy']);
        $event = Event::create(['organisation_id' => $school->id, 'slug' => 'innovation-day', 'name' => 'Innovation Day', 'settings' => []]);
        $this->assertTrue($event->organisation->is($school));
        $this->assertSame(['innovation-day'], $school->events()->pluck('slug')->all());
        // The current event is still the install's own.
        Event::forgetCurrent();
        $this->assertSame(config('event.slug'), Event::current()->slug);
    }

    public function test_an_organisation_with_events_cannot_be_deleted(): void
    {
        $this->seed(DemoSeeder::class);
        $this->expectException(QueryException::class);
        Event::current()->organisation->delete();
    }

    public function test_the_migration_moves_existing_events_into_one_organisation(): void
    {
        $this->seed(DemoSeeder::class);
        $migration = require database_path('migrations/2026_12_15_000001_create_organisations.php');
        $migration->down();
        DB::table('events')->insert(['slug' => 'second-event', 'name' => 'Second', 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $migration->up();
        $this->assertSame(1, DB::table('organisations')->count());
        $this->assertSame(0, DB::table('events')->whereNull('organisation_id')->count());
        $this->assertSame(2, DB::table('events')->count());
    }

    public function test_reset_keeps_the_organisation_and_its_event(): void
    {
        $this->seed(DemoSeeder::class);
        config(['genalpha.seed_demo_data' => false]);
        Artisan::call('genalpha:reset-registrations', ['--force' => true]);
        $this->assertSame(1, Organisation::count());
        $this->assertNotNull(Event::current()->organisation);
    }
}
