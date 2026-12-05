<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Guardian;
use App\Models\Registration;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Roadmap v3, J1: staff actions are recorded, with staff and codes only. */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function user(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    private function settingsPayload(array $changes = []): array
    {
        $base = [
            'ticket_note' => config('event.ticket_note'),
            'grand_finale_time' => '18:00', 'toto_tank_time' => '16:45',
            'capacity_teens' => 80, 'capacity_adults' => 40, 'capacity_teams' => 10,
            'phases' => config('event.run_of_show'),
        ];
        foreach (array_keys(config('event.criteria')) as $k) {
            $base["weight_$k"] = 1;
        }

        return array_merge($base, $changes);
    }

    public function test_settings_changes_name_the_keys_that_changed(): void
    {
        $organiser = $this->user('organiser');
        $this->actingAs($organiser)->put('/admin/settings', $this->settingsPayload(['grand_finale_time' => '18:30']))->assertRedirect();

        $log = AuditLog::query()->where('action', 'settings.update')->sole();
        $this->assertSame($organiser->id, $log->user_id);
        $this->assertSame(['grand_finale_time'], $log->meta['changed']);
    }

    public function test_opening_guardian_contacts_and_exports_are_recorded(): void
    {
        $this->actingAs($this->user('safeguarding_lead'))->get('/admin/safeguarding')->assertOk();
        $this->confirmed()->actingAs($this->user('organiser'))->get('/admin/registrations/export')->assertOk();
        $this->confirmed()->actingAs($this->user('organiser'))->get('/admin/handover.csv')->assertOk();

        $this->assertSame(1, AuditLog::where('action', 'safeguarding.view')->where('user_id', $this->user('safeguarding_lead')->id)->count());
        $this->assertSame(1, AuditLog::where('action', 'export.registrations')->count());
        $this->assertSame(1, AuditLog::where('action', 'export.handover')->count());
    }

    public function test_scores_and_withdrawals_are_recorded(): void
    {
        $team = Event::current()->teams()->orderBy('number')->first();
        $criteria = collect(config('event.criteria'))->map(fn () => 4)->all();
        $this->actingAs($this->user('judge'))->post('/judge/scores', ['team_id' => $team->id, 'criteria' => $criteria])->assertRedirect();

        $teen = Registration::where('role', 'teen')->first();
        $this->actingAs($this->user('organiser'))->post("/admin/registrations/{$teen->id}/withdraw")->assertRedirect();

        $this->assertSame('team '.$team->number, AuditLog::where('action', 'score.save')->sole()->subject);
        $this->assertSame($teen->code, AuditLog::where('action', 'registration.withdraw')->sole()->subject);
    }

    public function test_the_log_never_holds_a_teen_or_guardian_name_or_number(): void
    {
        $teen = Registration::where('role', 'teen')->whereNotNull('first_name')->first();
        $this->actingAs($this->user('safeguarding_lead'))->get('/admin/safeguarding');
        $this->actingAs($this->user('organiser'))->post("/admin/registrations/{$teen->id}/withdraw");
        $this->confirmed()->actingAs($this->user('organiser'))->get('/admin/registrations/export');

        $dump = AuditLog::all()->toJson();
        $this->assertNotEmpty(AuditLog::count());
        foreach (Registration::whereNotNull('first_name')->pluck('first_name') as $name) {
            $this->assertStringNotContainsString('"'.$name, $dump);
        }
        foreach (Guardian::all() as $g) {
            $this->assertStringNotContainsString($g->name, $dump);
            $this->assertStringNotContainsString($g->phone, $dump);
        }
    }

    public function test_only_the_safeguarding_lead_reads_the_log(): void
    {
        $this->actingAs($this->user('organiser'))->get('/admin/settings');
        $this->actingAs($this->user('organiser'))->get('/admin/audit')->assertForbidden();
        $this->actingAs($this->user('judge'))->get('/admin/audit')->assertForbidden();
        $this->confirmed()->actingAs($this->user('organiser'))->get('/admin/registrations/export');

        $this->actingAs($this->user('safeguarding_lead'))->get('/admin/audit')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/Audit')->where('total', 1)
                ->where('rows.0.action', 'Exported the registrations list')
                ->where('rows.0.who', $this->user('organiser')->name));
    }

    public function test_the_purge_clears_the_log_but_keeps_its_count(): void
    {
        $this->confirmed()->actingAs($this->user('organiser'))->get('/admin/registrations/export');
        $this->confirmed()->actingAs($this->user('organiser'))->get('/admin/handover.csv');

        $this->artisan('genalpha:purge-personal-data', ['--force' => true])->assertSuccessful();

        $this->assertSame(0, AuditLog::whereNotIn('action', ['audit.purged', 'data.purge'])->count());
        $this->assertSame(2, AuditLog::where('action', 'audit.purged')->sole()->meta['entries']);
        $this->assertSame(0, AuditLog::whereNotNull('ip')->count());
    }
}
