<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Guardian;
use App\Models\Organisation;
use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\User;
use App\Services\BackupService;
use App\Support\Alerts;
use App\Support\Audit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Each event's personal data goes once, on its own date, and nothing else goes with it (DECISIONS 133). */
class PurgeTest extends TestCase
{
    use RefreshDatabase;

    private Event $own;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-08 12:00');
        $this->seed(DemoSeeder::class);
        $this->own = Event::current();
        app(BackupService::class)->deleteAll();
    }

    protected function tearDown(): void
    {
        app(BackupService::class)->deleteAll();
        parent::tearDown();
    }

    private function nightly(): void
    {
        Event::forgetCurrent();
        $this->artisan('genalpha:purge-personal-data --if-due')->assertSuccessful();
        Event::forgetCurrent();
    }

    /** Another organisation's event, with one teen, a guardian, a message, an alert and an audit entry. */
    private function other(string $deletedOn): Event
    {
        $org = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy']);
        $event = Event::create(['organisation_id' => $org->id, 'slug' => 'innovation-day', 'name' => 'Innovation Day',
            'settings' => array_merge($this->own->settings, ['slug' => 'innovation-day', 'name' => 'Innovation Day', 'data_deletion_date' => $deletedOn])]);
        Event::use($event);
        $user = User::factory()->create(['email_verified_at' => now(), 'role' => null]);
        $user->giveRole('organiser', $event);
        $r = Registration::create(['event_id' => $event->id, 'role' => 'teen', 'status' => 'pending_consent', 'code' => 'T-9001', 'first_name' => 'Neema', 'age' => 15]);
        Guardian::create(['registration_id' => $r->id, 'name' => 'Sample Parent', 'phone' => '+254700000001', 'email' => 'parent@example.org']);
        OutboundMessage::create(['driver' => 'log', 'to' => 'parent@example.org', 'body' => 'secret consent link', 'status' => 'logged', 'registration_id' => $r->id]);
        Alerts::raise('notice', 'other-alert', 'Hello', 'From the other event');
        Audit::record('team.draw');
        Event::forgetCurrent();

        return $event;
    }

    private function teenName(Event $event): ?string
    {
        return Registration::anyEvent()->where('event_id', $event->id)->where('role', 'teen')->orderBy('id')->first()->first_name;
    }

    public function test_it_waits_for_the_date_then_runs_once_and_leaves_a_backup(): void
    {
        app(BackupService::class)->run();
        $this->nightly();
        $this->assertNotNull($this->teenName($this->own));

        $this->travelTo('2027-02-09 02:30');
        $this->nightly();
        $this->assertNull($this->teenName($this->own));
        $this->assertSame(0, Guardian::query()->count());
        $this->assertNotNull($this->own->fresh()->purged_at);
        // The one backup left was made after the purge: no guardian is in it.
        $files = app(BackupService::class)->list();
        $this->assertCount(1, $files);
        $this->assertSame(0, app(BackupService::class)->verify(app(BackupService::class)->path($files[0]['name']))['tables']['guardians']);

        // Every night after: nothing is signed out, cleared or deleted.
        DB::table('sessions')->insert(['id' => 's1', 'payload' => '', 'last_activity' => time()]);
        Audit::record('team.draw');
        $this->travelTo('2027-02-10 01:30');
        app(BackupService::class)->run();
        $this->travelTo('2027-02-10 02:30');
        $this->nightly();
        $this->assertCount(2, app(BackupService::class)->list());
        $this->assertSame(1, DB::table('sessions')->count());
        $this->assertSame(1, AuditLog::where('action', 'team.draw')->count());
        $this->assertSame(1, AuditLog::where('action', 'data.purge')->count());
    }

    public function test_details_that_arrive_after_the_purge_go_the_next_night(): void
    {
        $this->travelTo('2027-02-09 02:30');
        $this->nightly();
        Registration::query()->where('role', 'teen')->first()->update(['first_name' => 'Late']);
        $this->travelTo('2027-02-10 02:30');
        $this->nightly();
        $this->assertSame(0, Registration::query()->whereNotNull('first_name')->count());
    }

    public function test_the_own_events_purge_leaves_other_organisations_alone(): void
    {
        $other = $this->other('2027-05-01');
        DB::table('sessions')->insert(['id' => 's1', 'payload' => '', 'last_activity' => time()]);
        app(BackupService::class)->run();

        $this->travelTo('2027-02-09 02:30');
        $this->nightly();

        $this->assertNull($this->teenName($this->own));
        $this->assertSame('Neema', $this->teenName($other));
        $this->assertNull($other->fresh()->purged_at);
        $this->assertSame(1, OutboundMessage::anyEvent()->where('event_id', $other->id)->count());
        $this->assertSame(1, AuditLog::where('event_id', $other->id)->count());
        $this->assertSame(1, DB::table('notifications')->where('data->event_id', $other->id)->count());
        $this->assertSame(1, DB::table('sessions')->count());
        $this->assertCount(1, app(BackupService::class)->list());

        // Shared backups run out by themselves within KEEP days.
        $this->travelTo('2027-02-23 12:01');
        app(BackupService::class)->run();
        $this->assertCount(1, app(BackupService::class)->list());
        $this->assertStringContainsString('2027-02-23', app(BackupService::class)->list()[0]['name']);
    }

    public function test_another_organisations_event_is_purged_on_its_own_date(): void
    {
        $other = $this->other('2027-02-01');
        $this->nightly();

        $this->assertNull($this->teenName($other));
        $this->assertSame(0, Guardian::anyEvent()->whereHas('registration', fn ($q) => $q->withoutGlobalScopes()->where('event_id', $other->id))->count());
        $this->assertSame(0, OutboundMessage::anyEvent()->where('event_id', $other->id)->count());
        $this->assertSame(0, DB::table('notifications')->where('data->event_id', $other->id)->count());
        $this->assertNotNull($this->teenName($this->own));
        $this->assertNull($this->own->fresh()->purged_at);
    }

    public function test_a_failed_backup_is_tried_again_the_next_night(): void
    {
        $this->travelTo('2027-02-09 02:30');
        $this->mock(BackupService::class)->shouldReceive('run')->andThrow(new \RuntimeException('disk full'));
        $this->artisan('genalpha:purge-personal-data --if-due')->assertFailed();
        $this->assertNull($this->own->fresh()->purged_at);
        $this->app->forgetInstance(BackupService::class);
    }

    public function test_one_organisations_staff_never_see_anothers_messages_or_audit_log(): void
    {
        $this->other('2027-05-01');
        $lead = User::query()->withRole('safeguarding_lead', $this->own)->firstOrFail();
        $bodies = $this->actingAs($lead)->get('/admin/messages')->assertOk()->viewData('page')['props']['rows'];
        $this->assertStringNotContainsString('secret consent link', json_encode($bodies));
        $this->actingAs($lead)->get('/admin/audit')->assertOk()->assertInertia(fn ($p) => $p->where('total', AuditLog::where('event_id', $this->own->id)->count()));
    }

    public function test_what_was_stored_before_gets_its_event(): void
    {
        $other = $this->other('2027-05-01');
        $user = AuditLog::where('event_id', $other->id)->sole();
        $user->forceFill(['user_id' => User::query()->withRole('organiser', $other)->sole()->id])->save();
        DB::table('audit_logs')->insert(['action' => 'server.thing', 'created_at' => now()]);

        $migration = require database_path('migrations/2026_12_26_000001_scope_logs_and_purge_to_events.php');
        $migration->down();
        $migration->up();

        $this->assertSame($other->id, (int) DB::table('outbound_messages')->where('registration_id', Registration::anyEvent()->where('event_id', $other->id)->value('id'))->value('event_id'));
        $this->assertSame($other->id, (int) DB::table('audit_logs')->where('id', $user->id)->value('event_id'));
        $this->assertSame($this->own->id, (int) DB::table('audit_logs')->where('action', 'server.thing')->value('event_id'));
        $this->assertSame(0, DB::table('outbound_messages')->whereNull('event_id')->count());
    }

    public function test_public_forms_close_after_the_events_day(): void
    {
        $settings = $this->own->settings;
        unset($settings['registration_closes']);
        $this->own->forceFill(['settings' => $settings])->save();
        $before = Registration::anyEvent()->count();

        $this->travelTo('2026-12-13 23:00');
        $this->get('/school')->assertOk()->assertInertia(fn ($p) => $p->component('Public/School'));
        $this->travelTo('2026-12-14 00:01');
        foreach (['/register', '/family', '/school', '/participant', '/kiosk'] as $path) {
            $this->get($path)->assertOk()->assertInertia(fn ($p) => $p->component('Public/RegistrationClosed'));
        }
        foreach (['/register' => '/register', '/family' => '/family', '/school' => '/school', '/participant' => '/participant', '/kiosk/self' => '/kiosk', '/kiosk/family' => '/kiosk'] as $post => $to) {
            $this->post($post, ['role' => 'teen'])->assertStatus(303)->assertRedirect($to);
        }
        $this->assertSame($before, Registration::anyEvent()->count());
    }
}
