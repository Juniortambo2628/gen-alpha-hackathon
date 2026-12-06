<?php

// Copy of okjt/laravel-kit 0.28 (Okjt\Kit\Health, OKJT#91). Delete when GenAlpha adopts laravel-kit (DECISIONS 86).

namespace App\Health;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The checks every project gets. Each answers in words a non-developer can act on. */
final class DefaultChecks
{
    public const NAMES = ['database', 'cache', 'mail', 'queue', 'storage', 'app', 'scheduler'];

    public const LABELS = [
        'database' => 'Database', 'cache' => 'Cache', 'mail' => 'Email', 'queue' => 'Background jobs',
        'storage' => 'File storage', 'app' => 'App settings', 'scheduler' => 'Scheduled tasks',
    ];

    public static function database(): Check
    {
        DB::connection()->getPdo();

        return Check::ok('Connected ('.DB::connection()->getDriverName().')');
    }

    public static function cache(): Check
    {
        $key = 'okjt.health.'.Str::random(8);
        Cache::put($key, 'yes', 10);
        $back = Cache::pull($key);

        return $back === 'yes'
            ? Check::ok('Working ('.config('cache.default').')')
            : Check::error('Saved a value but could not read it back ('.config('cache.default').')');
    }

    public static function mail(): Check
    {
        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['log', 'array'], true)) {
            return Check::warning("Nothing is sent: the mailer is \"{$mailer}\"");
        }
        if ($mailer === 'smtp' && ! config('mail.mailers.smtp.host')) {
            return Check::error('SMTP is chosen but has no host');
        }
        $from = (string) config('mail.from.address');
        if ($from === '' || str_ends_with($from, '@example.com')) {
            return Check::warning("Sends with {$mailer}, but the from address is not set");
        }
        $where = $mailer === 'smtp' ? config('mail.mailers.smtp.host').':'.config('mail.mailers.smtp.port') : $mailer;

        return Check::ok("Sends with {$where}, from {$from}");
    }

    public static function queue(): Check
    {
        $connection = (string) config('queue.default');
        if ($connection === 'sync') {
            return Check::ok('Jobs run straight away (sync)');
        }
        $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        if ($connection === 'database' && Schema::hasTable('jobs')) {
            $oldest = DB::table('jobs')->min('created_at');
            $waiting = DB::table('jobs')->count();
            if ($oldest && Carbon::createFromTimestamp((int) $oldest)->lt(now()->subMinutes(15))) {
                return Check::warning("{$waiting} jobs waiting, the oldest for over 15 minutes: is the queue worker running?");
            }
            if ($failed) {
                return Check::warning("{$failed} failed jobs to look at; {$waiting} waiting");
            }

            return Check::ok("{$waiting} jobs waiting (database)");
        }

        return $failed ? Check::warning("{$failed} failed jobs to look at ({$connection})") : Check::ok("Connection: {$connection}");
    }

    public static function storage(): Check
    {
        $disk = (string) config('filesystems.default');
        $path = '.okjt-health-'.Str::random(8);
        Storage::disk($disk)->put($path, 'ok');
        $read = Storage::disk($disk)->get($path);
        Storage::disk($disk)->delete($path);

        return $read === 'ok' ? Check::ok("Can write and read files ({$disk})") : Check::error("Could not read back a file ({$disk})");
    }

    public static function app(): Check
    {
        if (! config('app.key')) {
            return Check::error('APP_KEY is not set');
        }
        if (app()->environment('production') && config('app.debug')) {
            return Check::error('Debug mode is on in production: error pages show secrets');
        }
        if (app()->environment('production') && ! str_starts_with((string) config('app.url'), 'https://')) {
            return Check::warning('APP_URL is not https');
        }

        return Check::ok(ucfirst((string) app()->environment()).', debug '.(config('app.debug') ? 'on' : 'off'));
    }

    public static function scheduler(): Check
    {
        $last = Cache::get(Health::HEARTBEAT_KEY);
        if (! $last) {
            return Check::warning('No sign of the scheduler yet: is the cron entry for schedule:run there?');
        }
        $at = Carbon::parse($last);

        return $at->lt(now()->subMinutes(5))
            ? Check::error('The scheduler last ran '.$at->diffForHumans().': check the cron entry for schedule:run')
            : Check::ok('Ran '.$at->diffForHumans());
    }
}
