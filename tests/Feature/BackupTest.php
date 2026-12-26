<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Registration;
use App\Models\User;
use App\Services\BackupService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/** Roadmap v3, J7: nightly encrypted backups. */
class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = sys_get_temp_dir().'/genalpha-backup-test-'.uniqid();
        File::ensureDirectoryExists($this->storage);
        $this->app->useStoragePath($this->storage);
        $this->seed(DemoSeeder::class);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return User::withRole($role)->firstOrFail();
    }

    public function test_a_backup_is_encrypted_complete_and_restorable(): void
    {
        $this->artisan('backups:run')->assertSuccessful();
        $file = app(BackupService::class)->list()[0]['name'];
        $path = BackupService::dir().'/'.$file;

        $zip = new ZipArchive;
        $zip->open($path);
        $this->assertSame(ZipArchive::EM_AES_256, $zip->statName('tables/registrations.json')['encryption_method']);
        $this->assertFalse($zip->getFromName('tables/registrations.json'), 'readable without the password');
        $this->assertNotFalse($zip->locateName('tables/registrations.json'));
        $this->assertFalse($zip->locateName('tables/sessions.json'));
        $zip->close();

        $this->artisan('backups:verify')->assertSuccessful();

        $teens = Registration::where('role', 'teen')->count();
        Registration::query()->delete();
        $this->artisan('backups:restore', ['file' => $file, '--force' => true])->assertSuccessful();
        $this->assertSame($teens, Registration::where('role', 'teen')->count());
    }

    public function test_a_backup_does_not_open_with_another_password(): void
    {
        $path = app(BackupService::class)->run();
        config(['genalpha.backup_password' => 'not-the-one']);

        $this->expectException(RuntimeException::class);
        app(BackupService::class)->verify($path);
    }

    public function test_only_the_latest_fourteen_are_kept(): void
    {
        $this->travelTo('2026-11-17 01:30');
        for ($i = 1; $i <= 16; $i++) {
            touch(BackupService::dir().sprintf('/genalpha-2026-11-%02d-010000.zip', $i));
        }
        app(BackupService::class)->run();

        $names = array_column(app(BackupService::class)->list(), 'name');
        $this->assertCount(14, $names);
        $this->assertNotContains('genalpha-2026-11-03-010000.zip', $names);
        $this->assertContains('genalpha-2026-11-16-010000.zip', $names);
    }

    public function test_organisers_back_up_but_only_the_safeguarding_lead_downloads(): void
    {
        $this->actingAs($this->user('organiser'))->post('/admin/backups')->assertRedirect()->assertSessionHas('success');
        $name = app(BackupService::class)->list()[0]['name'];

        $this->actingAs($this->user('organiser'))->get('/admin/settings')
            ->assertInertia(fn ($p) => $p->where('backups.canDownload', false)->where('backups.files.0.name', $name)->where('backups.last.ok', true));
        $this->actingAs($this->user('safeguarding_lead'))->get("/admin/backups/{$name}")->assertRedirect('/confirm-password');
        $this->confirmed()->actingAs($this->user('organiser'))->get("/admin/backups/{$name}")->assertForbidden();
        $this->confirmed()->actingAs($this->user('safeguarding_lead'))->get("/admin/backups/{$name}")->assertOk();
        $this->confirmed()->actingAs($this->user('safeguarding_lead'))->get('/admin/backups/..%2F..%2F.env')->assertNotFound();

        $this->assertSame(1, AuditLog::where('action', 'backup.download')->count());
    }

    public function test_the_purge_replaces_every_older_backup(): void
    {
        $this->travelTo('2026-12-20 01:30');
        $old = basename(app(BackupService::class)->run());
        $this->travelTo('2026-12-21 02:30');
        $this->artisan('genalpha:purge-personal-data', ['--force' => true])->assertSuccessful();

        $names = array_column(app(BackupService::class)->list(), 'name');
        $this->assertCount(1, $names);
        $this->assertNotContains($old, $names);
    }
}
