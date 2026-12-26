<?php

namespace App\Services;

use App\Support\Alerts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use ZipArchive;

/**
 * Roadmap v3, J7: a nightly copy of the database in an AES-256 encrypted zip.
 *
 * The dump is plain JSON (one entry per table, plus a manifest of row counts), so it needs no
 * mysqldump on the server and opens on any computer with 7-Zip and the backup password. Backups
 * hold personal data, so none is kept for over KEEP days, and the purge replaces them (App\Services\PersonalDataPurge).
 */
class BackupService
{
    /** Framework tables that need no backup: sign-ins, cache and queues. */
    public const SKIP = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens', 'migrations'];

    public const KEEP = 14;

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

    /** Writes a new backup, checks it opens, drops the old ones. Returns the path. */
    public function run(): string
    {
        try {
            $path = self::dir().'/genalpha-'.now()->format('Y-m-d-His').'.zip';
            $manifest = ['created_at' => now()->toIso8601String(), 'app' => config('app.name'), 'tables' => []];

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
            $this->prune();
            self::setStatus(['at' => now()->toIso8601String(), 'ok' => true, 'file' => basename($path)]);

            return $path;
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

        return $data['manifest'];
    }

    /** Replaces the tables in the backup with its contents, in one transaction. */
    public function restore(string $path): array
    {
        $data = $this->read($path);
        // Parents before children, so foreign keys hold even where they can't be switched off.
        $order = array_values(array_filter(self::dependencyOrder(), fn ($t) => array_key_exists($t, $data['tables'])));
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($data, $order) {
                foreach (array_reverse($order) as $table) {
                    DB::table($table)->delete();
                }
                foreach ($order as $table) {
                    foreach (array_chunk($data['tables'][$table], 200) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return $data['manifest'];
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
        if (! preg_match('/^genalpha-[0-9-]+\.zip$/', $name)) {
            return null;
        }
        $path = self::dir().'/'.$name;

        return is_file($path) ? $path : null;
    }

    public function deleteAll(?string $except = null): int
    {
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
    private function prune(): void
    {
        $oldest = 'genalpha-'.now()->subDays(self::KEEP)->format('Y-m-d-His').'.zip';
        foreach (array_column($this->list(), 'name') as $name) {
            if ($name < $oldest) { // the name is the time it was made
                @unlink(self::dir().'/'.$name);
            }
        }
        foreach (array_slice(array_column($this->list(), 'name'), self::KEEP) as $old) {
            @unlink(self::dir().'/'.$old);
        }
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
        $zip->close();

        return ['manifest' => $manifest, 'tables' => $tables];
    }
}
