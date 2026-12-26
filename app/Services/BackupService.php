<?php

namespace App\Services;

use App\Support\Alerts;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\File as HttpFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Roadmap v3, J7: a nightly copy of the database in an AES-256 encrypted zip.
 *
 * The dump is plain JSON (one entry per table, plus a manifest of row counts), so it needs no
 * mysqldump on the server and opens on any computer with 7-Zip and the backup password. Backups
 * hold personal data, so none is kept for over KEEP days, and the purge replaces them (App\Services\PersonalDataPurge).
 *
 * The kit has backups too (Okjt\Kit\Backups), but writes them unencrypted, so these stay ours (DECISIONS 136). From the
 * kit's: a copy off this server, uploaded files, a safety copy before a restore, and a restore tried out for real.
 */
class BackupService
{
    /** Framework tables that need no backup: sign-ins, cache and queues. */
    public const SKIP = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens', 'migrations'];

    public const KEEP = 14;

    /** Folders of uploaded files on the local disk that a backup includes: the organisations' logos. */
    private const UPLOADS = ['brand'];

    private const NAME = '/^genalpha-[0-9-]+\.zip$/';

    private const REHEARSAL = 'backup_rehearsal';

    public static function dir(): string
    {
        $dir = config('genalpha.backup_dir') ?: storage_path('app/private/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        return $dir;
    }

    /** BACKUP_PASSWORD from .env, or one derived from the app key (`php artisan backups:password` shows it). */
    public static function password(): string
    {
        return (string) (config('genalpha.backup_password') ?: substr(hash_hmac('sha256', 'genalpha-backup', (string) config('app.key')), 0, 32));
    }

    public static function tables(): array
    {
        return collect(Schema::getTables())->pluck('name')->reject(fn ($t) => in_array($t, self::SKIP, true))->sort()->values()->all();
    }

    /**
     * Writes a new backup, checks it opens, drops the old ones and copies it off this server. Returns the path.
     *
     * @param  string|null  $keep  the name of an older backup not to drop: the one about to be restored
     */
    public function run(?string $keep = null): string
    {
        try {
            // Never over another backup: the safety copy can come in the same second as the one about to be restored.
            for ($at = now(); is_file($path = self::dir().'/genalpha-'.$at->format('Y-m-d-His').'.zip'); $at = $at->copy()->addSecond());
            $manifest = ['created_at' => now()->toIso8601String(), 'app' => config('app.name'), 'tables' => [], 'files' => []];

            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the backup file.');
            }
            $zip->setPassword(self::password());
            foreach (self::tables() as $table) {
                $rows = DB::table($table)->get()->map(fn ($r) => (array) $r)->all();
                $manifest['tables'][$table] = count($rows);
                $name = "tables/{$table}.json";
                $zip->addFromString($name, json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                $zip->setEncryptionName($name, ZipArchive::EM_AES_256);
            }
            foreach (self::uploads() as $file) {
                $contents = (string) Storage::disk('local')->get($file);
                $manifest['files'][$file] = hash('sha256', $contents);
                $zip->addFromString("files/{$file}", $contents);
                $zip->setEncryptionName("files/{$file}", ZipArchive::EM_AES_256);
            }
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
            $zip->setEncryptionName('manifest.json', ZipArchive::EM_AES_256);
            $zip->addFromString('README.txt', "Toto Tech Fest Hackathon database backup, {$manifest['created_at']}.\n"
                ."Encrypted (AES-256). Open with 7-Zip and the backup password; the server shows it with: php artisan backups:password\n"
                ."Restore on the server with: php artisan backups:restore <this file>\n"
                ."Holds personal data: keep it off shared drives, and delete it by the data-deletion date.\n");
            if (! $zip->close()) {
                throw new RuntimeException('Could not finish writing the backup file.');
            }
            chmod($path, 0600);

            $this->verify($path);
            $this->prune($keep);
        } catch (\Throwable $e) {
            Alerts::raise('backup', 'backup:'.now()->format('Ymd'), 'The backup failed',
                'Open Event settings, Backups, and press Back Up Now. If it fails again, tell the server owner.', '/admin/settings', 'site');
            try {
                self::setStatus(['at' => now()->toIso8601String(), 'ok' => false, 'error' => mb_substr($e->getMessage(), 0, 200)]);
            } catch (\Throwable) {
                // the backup folder itself is the problem; the alert above still goes out
            }
            throw $e;
        }
        self::setStatus(['at' => now()->toIso8601String(), 'ok' => true, 'file' => basename($path), 'offsite' => $this->copyOffsite($path)]);

        return $path;
    }

    /** The disk that holds copies away from this server, if one is set (BACKUP_OFFSITE_DISK). */
    public static function offsite(): ?Filesystem
    {
        $disk = config('okjt.backups.offsite.disk');

        return $disk ? Storage::disk($disk) : null;
    }

    private static function offsiteFolder(): string
    {
        return trim((string) config('okjt.backups.offsite.path', 'backups'), '/');
    }

    /** @return list<string> the paths of this site's copies on the off-site disk, newest first */
    private static function offsiteCopies(Filesystem $disk): array
    {
        return collect($disk->files(self::offsiteFolder()))->filter(fn ($f) => preg_match(self::NAME, basename($f)))->sortDesc()->values()->all();
    }

    /**
     * Copies a backup off this server and drops the copies past KEEP days there too. A failure raises an alert and
     * leaves the backup here alone. Null when no off-site disk is set.
     *
     * @return array{ok: bool, error?: string}|null
     */
    private function copyOffsite(string $path): ?array
    {
        try {
            if (! $disk = self::offsite()) {
                return null;
            }
            $copy = trim(self::offsiteFolder().'/'.basename($path), '/');
            if ($disk->putFileAs(self::offsiteFolder(), new HttpFile($path), basename($path)) === false || $disk->size($copy) !== filesize($path)) {
                throw new RuntimeException('The copy did not arrive complete.');
            }
            $old = self::expired(array_map('basename', self::offsiteCopies($disk)));
            foreach ($old as $name) {
                if (! $disk->delete(trim(self::offsiteFolder().'/'.$name, '/'))) {
                    throw new RuntimeException('An old copy could not be deleted.');
                }
            }

            return ['ok' => true];
        } catch (\Throwable $e) {
            report($e);
            Alerts::raise('backup', 'backup-offsite:'.now()->format('Ymd'), 'The off-site backup failed',
                'The backup on this server is fine, but its copy elsewhere is not up to date. Tell the server owner.', '/admin/health', 'site');

            // The provider's message can name the bucket and the account: the log has it, the staff pages do not.
            return ['ok' => false, 'error' => class_basename($e)];
        }
    }

    /** @return list<string> */
    private static function uploads(): array
    {
        return collect(self::UPLOADS)->flatMap(fn ($dir) => Storage::disk('local')->allFiles($dir))->sort()->values()->all();
    }

    /** Opens the zip with the password and checks every table's row count against its manifest. */
    public function verify(string $path): array
    {
        $data = $this->read($path);
        foreach ($data['manifest']['tables'] as $table => $count) {
            if (! array_key_exists($table, $data['tables']) || count($data['tables'][$table]) !== $count) {
                throw new RuntimeException("Backup is incomplete: {$table} does not match its manifest.");
            }
        }
        foreach ($data['manifest']['files'] ?? [] as $file => $hash) {
            if (hash('sha256', $data['files'][$file]) !== $hash) {
                throw new RuntimeException("Backup is incomplete: {$file} does not match its manifest.");
            }
        }

        return $data['manifest'];
    }

    /** Replaces the tables in the backup with its contents, in one transaction, and puts the uploaded files back. */
    public function restore(string $path): array
    {
        $data = $this->read($path);
        $this->restoreTables($data);
        foreach ($data['files'] as $file => $contents) {
            Storage::disk('local')->put($file, $contents);
        }

        return $data['manifest'];
    }

    /**
     * Proves a backup restores, without touching the real data: builds an empty database in memory with today's
     * tables, restores into it and counts the rows.
     */
    public function rehearse(string $path): array
    {
        $data = $this->read($path);
        $before = DB::getDefaultConnection();
        config(['database.connections.'.self::REHEARSAL => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        DB::purge(self::REHEARSAL);
        try {
            DB::setDefaultConnection(self::REHEARSAL);
            if (Artisan::call('migrate', ['--database' => self::REHEARSAL, '--force' => true]) !== 0) {
                throw new RuntimeException('Could not build the database to try the backup in.');
            }
            DB::setDefaultConnection(self::REHEARSAL);
            $this->restoreTables($data);
            $here = self::tables();
            foreach ($data['manifest']['tables'] as $table => $count) {
                $restored = in_array($table, $here, true) ? DB::table($table)->count() : 0;
                if ($restored !== $count) {
                    throw new RuntimeException("{$table}: {$restored} of {$count} rows came back.");
                }
            }
        } finally {
            DB::setDefaultConnection($before);
            DB::purge(self::REHEARSAL);
        }

        return $data['manifest'];
    }

    private function restoreTables(array $data): void
    {
        // Parents before children, so foreign keys hold even where they can't be switched off.
        $order = array_values(array_filter(self::dependencyOrder(), fn ($t) => array_key_exists($t, $data['tables'])));
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($data, $order) {
                foreach (array_reverse($order) as $table) {
                    DB::table($table)->delete();
                }
                foreach ($order as $table) {
                    // An older backup may hold a column that has since been dropped.
                    $columns = array_flip(Schema::getColumnListing($table));
                    $rows = array_map(fn ($row) => array_intersect_key($row, $columns), $data['tables'][$table]);
                    foreach (array_chunk($rows, 200) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    /** The backed-up tables, each after the tables it points to. */
    public static function dependencyOrder(): array
    {
        $tables = self::tables();
        $deps = [];
        foreach ($tables as $t) {
            $deps[$t] = collect(Schema::getForeignKeys($t))->pluck('foreign_table')
                ->filter(fn ($f) => $f !== $t && in_array($f, $tables, true))->unique()->values()->all();
        }
        $order = [];
        while ($deps) {
            $ready = array_keys(array_filter($deps, fn ($d) => ! array_diff($d, $order)));
            if (! $ready) { // a cycle: take the rest as they are
                $ready = array_keys($deps);
            }
            foreach ($ready as $t) {
                $order[] = $t;
                unset($deps[$t]);
            }
        }

        return $order;
    }

    /** @return list<array{name: string, size: int, at: string}> newest first */
    public function list(): array
    {
        return collect(glob(self::dir().'/genalpha-*.zip') ?: [])
            ->sortDesc()->values()
            ->map(fn ($f) => ['name' => basename($f), 'size' => filesize($f), 'at' => date(DATE_ATOM, filemtime($f))])
            ->all();
    }

    public function path(string $name): ?string
    {
        if (! preg_match(self::NAME, $name)) {
            return null;
        }
        $path = self::dir().'/'.$name;

        return is_file($path) ? $path : null;
    }

    /** Every backup but one, here and off-site. Throws when the off-site copies cannot be deleted. */
    public function deleteAll(?string $except = null): int
    {
        if ($disk = self::offsite()) {
            $copies = array_values(array_filter(self::offsiteCopies($disk), fn ($f) => basename($f) !== $except));
            if ($copies && ! $disk->delete($copies)) {
                throw new RuntimeException('The off-site backups could not be deleted.');
            }
        }
        $files = array_filter(glob(self::dir().'/genalpha-*.zip') ?: [], fn ($f) => basename($f) !== $except);
        array_map('unlink', $files);

        return count($files);
    }

    /** The last run, kept next to the backups so cache clears on deploy don't lose it. */
    public static function status(): ?array
    {
        $file = self::dir().'/last-run.json';

        return is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    }

    private static function setStatus(array $status): void
    {
        file_put_contents(self::dir().'/last-run.json', json_encode($status));
    }

    /** Runs only after a new backup was written and checked: the newest KEEP, and none older than KEEP days. */
    private function prune(?string $keep): void
    {
        foreach (self::expired(array_column($this->list(), 'name')) as $name) {
            if ($name !== $keep) {
                @unlink(self::dir().'/'.$name);
            }
        }
    }

    /**
     * @param  list<string>  $names  newest first
     * @return list<string> those past KEEP days, and any beyond the newest KEEP
     */
    private static function expired(array $names): array
    {
        $oldest = 'genalpha-'.now()->subDays(self::KEEP)->format('Y-m-d-His').'.zip'; // the name is the time it was made

        return array_values(array_filter($names, fn ($name, $i) => $i >= self::KEEP || $name < $oldest, ARRAY_FILTER_USE_BOTH));
    }

    private function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Could not open the backup file.');
        }
        $zip->setPassword(self::password());
        $manifest = $zip->getFromName('manifest.json');
        if ($manifest === false) {
            $zip->close();
            throw new RuntimeException('Could not read the backup: wrong password or damaged file.');
        }
        $manifest = json_decode($manifest, true, 512, JSON_THROW_ON_ERROR);
        $tables = [];
        foreach (array_keys($manifest['tables']) as $table) {
            $json = $zip->getFromName("tables/{$table}.json");
            if ($json === false) {
                $zip->close();
                throw new RuntimeException("Backup is incomplete: {$table} is missing.");
            }
            $tables[$table] = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        }
        $files = [];
        foreach (array_keys($manifest['files'] ?? []) as $file) {
            // Only into the folders a backup takes files from, whatever the zip says.
            $known = in_array(strstr($file, '/', true), self::UPLOADS, true) && ! str_contains($file, '..');
            $contents = $known ? $zip->getFromName("files/{$file}") : false;
            if ($contents === false) {
                $zip->close();
                throw new RuntimeException("Backup is incomplete: {$file} is missing.");
            }
            $files[$file] = $contents;
        }
        $zip->close();

        return ['manifest' => $manifest, 'tables' => $tables, 'files' => $files];
    }
}
