<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\OutboundMessage;
use App\Models\User;
use App\Services\BackupService;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Okjt\Kit\Health\Health;
use Tests\TestCase;

/** DECISIONS 86: System health for organisers, the kit's checks and GenAlpha's, with counts and no names. */
class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function user(string $role): User
    {
        return User::withRole($role)->first();
    }

    public function test_organisers_see_the_report_and_nobody_else_does(): void
    {
        $this->get('/admin/health')->assertRedirect('/login');
        $this->actingAs($this->user('judge'))->get('/admin/health')->assertForbidden();
        $this->actingAs($this->user('mentor'))->get('/admin/health')->assertForbidden();

        $this->actingAs($this->user('organiser'))->get('/admin/health')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/Health')
                ->where('report.checks.database.status', 'ok')
                ->has('report.checks.backups')->has('report.checks.messages')->has('report.checks.staff_security')
                ->has('report.counts.Teens registered'));
    }

    public function test_the_report_carries_no_names_or_contact_details(): void
    {
        $json = json_encode(Health::run());
        foreach (['Amani', 'Wanjiru', 'Sample Parent', '+2547000', 'sample.parent', 'sample.mentor'] as $needle) {
            $this->assertStringNotContainsString($needle, $json);
        }
    }

    public function test_a_failed_message_turns_the_messages_check_red(): void
    {
        $this->assertNotSame('error', Health::run()['checks']['messages']['status']);
        OutboundMessage::create(['driver' => 'email', 'to' => 'p@gmail.com', 'body' => 'x', 'status' => 'failed']);
        $report = Health::run();
        $this->assertSame('error', $report['checks']['messages']['status']);
        $this->assertSame('degraded', $report['status']);
    }

    public function test_the_backup_check_wants_a_backup_from_the_last_day(): void
    {
        $this->assertSame('warning', Health::run()['checks']['backups']['status'], 'None yet');
        $dir = BackupService::dir();
        @mkdir($dir, 0775, true);
        $file = $dir.'/genalpha-2026-12-01-013000.zip';
        file_put_contents($file, 'x');
        try {
            touch($file, now()->subDays(3)->getTimestamp());
            $this->assertSame('error', Health::run()['checks']['backups']['status']);
            touch($file, now()->subHour()->getTimestamp());
            $this->assertSame('ok', Health::run()['checks']['backups']['status']);
        } finally {
            @unlink($file);
        }
    }

    public function test_sign_in_rules_switched_off_are_flagged(): void
    {
        config(['genalpha.require_two_factor' => false]);
        $this->assertSame('warning', Health::run()['checks']['staff_security']['status']);
        config(['genalpha.require_two_factor' => true]);
        $this->assertStringContainsString('not set it up yet', Health::run()['checks']['staff_security']['message']);
    }

    public function test_the_test_email_goes_only_to_the_organisers_own_address(): void
    {
        $organiser = $this->user('organiser');
        $this->actingAs($this->user('judge'))->post('/admin/health/test-email')->assertForbidden();
        $this->actingAs($organiser)->post('/admin/health/test-email', ['to' => 'someone@else.com'])->assertSessionHas('success');

        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $this->assertSame($organiser->email, $sent[0]->getOriginalMessage()->getTo()[0]->getAddress());
        $this->assertSame(1, AuditLog::where('action', 'health.test_email')->count());
    }

    public function test_the_command_reports_and_fails_on_a_red_check(): void
    {
        $this->artisan('okjt:health')->expectsOutputToContain('Nightly backup')->assertExitCode(0);
        OutboundMessage::create(['driver' => 'email', 'to' => 'p@gmail.com', 'body' => 'x', 'status' => 'failed']);
        $this->artisan('okjt:health')->assertExitCode(1);
    }

    public function test_the_scheduler_heartbeat_is_scheduled_and_read(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->description);
        $this->assertContains('okjt-health-heartbeat', $events->all());

        $this->assertSame('warning', Health::run()['checks']['scheduler']['status']);
        Health::heartbeat();
        $this->assertSame('ok', Health::run()['checks']['scheduler']['status']);
    }
}
