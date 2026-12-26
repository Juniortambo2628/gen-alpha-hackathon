<?php

namespace Tests\Feature;

use App\Health\EventChecks;
use App\Models\AuditLog;
use App\Models\Registration;
use App\Models\User;
use App\Services\BackupService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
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

    /** The kit's command of the same name writes the whole database unencrypted (DECISIONS 136). */
    public function test_the_kits_backup_command_writes_our_encrypted_backup(): void
    {
        $this->artisan('backups:create')->assertSuccessful();

        $this->assertCount(1, app(BackupService::class)->list());
        $this->assertDirectoryDoesNotExist(storage_path('app/backups'));
    }

    public function test_uploaded_logos_are_in_the_backup_and_come_back(): void
    {
        $disk = Storage::fake('local');
        $disk->put('brand/1/logo-0123456789abcdef.png', 'the logo');
        $disk->put('elsewhere/private.txt', 'not ours to copy');
        $path = app(BackupService::class)->run();
        $this->assertSame(['brand/1/logo-0123456789abcdef.png'], array_keys(app(BackupService::class)->verify($path)['files']));

        $zip = new ZipArchive;
        $zip->open($path);
        $this->assertFalse($zip->getFromName('files/brand/1/logo-0123456789abcdef.png'), 'readable without the password');
        $zip->close();

        $disk->delete('brand/1/logo-0123456789abcdef.png');
        $this->artisan('backups:restore', ['file' => basename($path), '--force' => true])->assertSuccessful();
        $this->assertSame('the logo', $disk->get('brand/1/logo-0123456789abcdef.png'));
    }

    public function test_a_backup_from_before_files_were_included_still_restores(): void
    {
        $path = app(BackupService::class)->run();
        $zip = new ZipArchive;
        $zip->open($path);
        $zip->setPassword(BackupService::password());
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        unset($manifest['files']);
        $manifest['tables']['events']--; // and one row short, to show the check still bites
        $zip->addFromString('manifest.json', json_encode($manifest));
        $zip->setEncryptionName('manifest.json', ZipArchive::EM_AES_256);
        $zip->close();
        try {
            app(BackupService::class)->verify($path);
            $this->fail('a wrong count was accepted');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('events', $e->getMessage());
        }

        $manifest['tables']['events']++;
        $zip->open($path);
        $zip->addFromString('manifest.json', json_encode($manifest));
        $zip->setPassword(BackupService::password());
        $zip->setEncryptionName('manifest.json', ZipArchive::EM_AES_256);
        $zip->close();
        $this->artisan('backups:restore', ['file' => basename($path), '--force' => true])->assertSuccessful();
    }

    public function test_a_restore_saves_the_current_data_first_and_can_be_undone(): void
    {
        $this->travelTo('2026-12-01 01:30');
        $old = basename(app(BackupService::class)->run());
        $this->travelTo('2026-12-20 10:00'); // the old one is past its 14 days, and must not be dropped under the restore
        Registration::where('role', 'teen')->firstOrFail()->update(['county' => 'Changed since']);

        $this->artisan('backups:restore', ['file' => $old, '--force' => true])->assertSuccessful();
        $this->assertSame(0, Registration::where('county', 'Changed since')->count());

        $safety = app(BackupService::class)->list()[0]['name'];
        $this->assertNotSame($old, $safety);
        $this->artisan('backups:restore', ['file' => $safety, '--force' => true, '--no-safety-copy' => true])->assertSuccessful();
        $this->assertSame(1, Registration::where('county', 'Changed since')->count());
    }

    public function test_two_backups_in_the_same_second_are_two_files(): void
    {
        $this->travelTo('2026-12-20 01:30');
        $first = app(BackupService::class)->run();
        $was = hash_file('sha256', $first);

        $this->assertNotSame($first, app(BackupService::class)->run());
        $this->assertSame($was, hash_file('sha256', $first));
    }

    public function test_a_backup_is_tried_out_without_touching_the_real_data(): void
    {
        app(BackupService::class)->run();
        $teens = Registration::where('role', 'teen')->count();
        Registration::where('role', 'teen')->firstOrFail()->update(['county' => 'Still here']);
        $connection = DB::getDefaultConnection();

        $this->artisan('backups:verify', ['--restore' => true])->expectsOutputToContain('It restores')->assertSuccessful();

        $this->assertSame($connection, DB::getDefaultConnection());
        $this->assertSame($teens, Registration::where('role', 'teen')->count());
        $this->assertSame(1, Registration::where('county', 'Still here')->count());
    }

    public function test_a_backup_that_would_not_restore_raises_an_alert(): void
    {
        DB::statement('create table left_over (id integer)');
        DB::table('left_over')->insert(['id' => 1]);
        app(BackupService::class)->run(); // holds a table that today's migrations do not make

        $this->artisan('backups:verify', ['--restore' => true])->expectsOutputToContain('left_over')->assertExitCode(1);
        $this->assertSame(1, $this->user('organiser')->notifications()->where('data->title', 'A backup would not restore')->count());
    }

    private function offsite()
    {
        config(['okjt.backups.offsite.disk' => 'offsite', 'okjt.backups.offsite.path' => 'site-a']);

        return Storage::fake('offsite');
    }

    public function test_each_backup_is_copied_off_the_server_and_old_copies_go(): void
    {
        $disk = $this->offsite();
        $disk->put('site-a/genalpha-2026-11-01-013000.zip', 'past its 14 days');
        $disk->put('site-a/notes.txt', 'not a backup');
        $disk->put('site-b/genalpha-2026-11-01-013000.zip', 'another site');
        $this->travelTo('2026-12-20 01:30');

        $path = app(BackupService::class)->run();

        $this->assertSame(file_get_contents($path), $disk->get('site-a/'.basename($path)));
        $this->assertEqualsCanonicalizing(['site-a/'.basename($path), 'site-a/notes.txt', 'site-b/genalpha-2026-11-01-013000.zip'], $disk->allFiles());
        $this->assertSame(['ok' => true], BackupService::status()['offsite']);
        $this->assertStringContainsString('with a copy off this server', EventChecks::backups()->message);
    }

    public function test_a_failed_copy_keeps_the_backup_and_is_reported(): void
    {
        config(['okjt.backups.offsite.disk' => 'offsite', 'filesystems.disks.offsite' => ['driver' => 'local', 'root' => '/dev/null/nowhere', 'throw' => true]]);

        $this->artisan('backups:run')->assertSuccessful();

        $this->assertCount(1, app(BackupService::class)->list());
        $this->assertTrue(BackupService::status()['ok']);
        $this->assertFalse(BackupService::status()['offsite']['ok']);
        $this->assertStringNotContainsString('nowhere', json_encode(BackupService::status()));
        $this->assertSame('error', EventChecks::backups()->status);
        $this->assertSame(1, $this->user('organiser')->notifications()->where('data->title', 'The off-site backup failed')->count());
    }

    public function test_the_purge_deletes_the_off_site_copies_too(): void
    {
        $disk = $this->offsite();
        $this->travelTo('2026-12-20 01:30');
        $old = basename(app(BackupService::class)->run());
        $disk->assertExists("site-a/{$old}");
        $this->travelTo('2026-12-21 02:30');

        $this->artisan('genalpha:purge-personal-data', ['--force' => true])->assertSuccessful();

        $this->assertSame(['site-a/'.app(BackupService::class)->list()[0]['name']], $disk->allFiles());
    }
}
