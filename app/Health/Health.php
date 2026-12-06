<?php

// Copy of okjt/laravel-kit 0.28 (Okjt\Kit\Health, OKJT#91). Delete when GenAlpha adopts laravel-kit (DECISIONS 86).

namespace App\Health;

use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * System health: the checks behind a project's health page (the dashboard
 * kit's AdminHealthPanel), `php artisan okjt:health`, and an uptime monitor.
 * Lifted from Naoa's Test Lab (TestController::healthCheck), whose checks
 * were fixed in code; here a project adds its own beside the kit's.
 *
 *   Health::check('backups', fn () => $lastBackup->isToday()
 *       ? Check::ok('Last backup at '.$lastBackup->format('H:i'))
 *       : Check::warning('No backup today'), label: 'Backups', group: 'Data');
 *
 * or in config: okjt.health.checks => ['backups' => App\Health\Backups::class]
 * (an invokable class). The kit's own checks (database, cache, mail, queue,
 * storage, app, and the scheduler when its heartbeat is on) come first;
 * okjt.health.defaults chooses which.
 *
 * run() answers { status: healthy|degraded|down, checks: { name: { label,
 * group, status, message, ms } }, counts, timestamp }: Naoa's shape, plus
 * labels, groups and timings. "down" means a check marked critical failed.
 */
final class Health
{
    public const HEARTBEAT_KEY = 'okjt.health.scheduler';

    /** @var array<string, array{run: Closure, label: string, group: ?string, critical: bool}> */
    private static array $checks = [];

    /** @var array<string, Closure> */
    private static array $counts = [];

    /** Adds a check, or replaces one with the same name (the kit's too). */
    public static function check(string $name, callable $check, ?string $label = null, ?string $group = null, bool $critical = false): void
    {
        self::$checks[$name] = [
            'run' => Closure::fromCallable($check),
            'label' => $label ?? ucfirst(str_replace(['_', '-'], ' ', $name)),
            'group' => $group,
            'critical' => $critical,
        ];
    }

    /** A number shown beside the checks, such as how many guests there are. */
    public static function count(string $label, callable $count): void
    {
        self::$counts[$label] = Closure::fromCallable($count);
    }

    /** Forgets one check, or every check and count added in code (tests). */
    public static function forget(?string $name = null): void
    {
        if ($name === null) {
            self::$checks = [];
            self::$counts = [];
        } else {
            unset(self::$checks[$name]);
        }
    }

    /** Runs every check. A slow or broken check never stops the others. */
    public static function run(): array
    {
        $results = [];
        foreach (self::all() as $name => $check) {
            $started = microtime(true);
            try {
                $result = Check::from(($check['run'])());
            } catch (Throwable $e) {
                $result = Check::error(self::short($e->getMessage() ?: class_basename($e)));
            }
            $results[$name] = [
                'label' => $check['label'],
                'group' => $check['group'],
                'status' => $result->status,
                'message' => $result->message,
                'critical' => $check['critical'],
                'ms' => (int) round((microtime(true) - $started) * 1000),
            ];
        }

        $counts = [];
        foreach (self::$counts as $label => $count) {
            try {
                $counts[$label] = $count();
            } catch (Throwable) {
                $counts[$label] = null;
            }
        }

        $errors = collect($results)->where('status', 'error');

        return [
            'status' => $errors->isEmpty() ? 'healthy' : ($errors->contains('critical', true) ? 'down' : 'degraded'),
            'checks' => $results,
            'counts' => $counts,
            'timestamp' => now()->toIso8601String(),
        ];
    }

    /** Called every minute by the scheduler when okjt.health.scheduler is on. */
    public static function heartbeat(): void
    {
        Cache::forever(self::HEARTBEAT_KEY, now()->toIso8601String());
    }

    /** The kit's checks the config asks for, then the project's (config, then code). */
    private static function all(): array
    {
        $checks = [];
        foreach ((array) config('okjt.health.defaults', DefaultChecks::NAMES) as $name) {
            if ($name === 'scheduler' && ! config('okjt.health.scheduler')) {
                continue;
            }
            if (method_exists(DefaultChecks::class, $name)) {
                $checks[$name] = [
                    'run' => Closure::fromCallable([DefaultChecks::class, $name]),
                    'label' => DefaultChecks::LABELS[$name] ?? ucfirst($name),
                    'group' => 'System',
                    'critical' => $name === 'database',
                ];
            }
        }
        foreach ((array) config('okjt.health.checks', []) as $name => $class) {
            $checks[$name] = [
                'run' => fn () => app($class)(),
                'label' => ucfirst(str_replace(['_', '-'], ' ', $name)),
                'group' => null,
                'critical' => false,
            ];
        }

        return array_merge($checks, self::$checks);
    }

    /** Messages are shown to staff: one line, no stack, no long SQL. */
    public static function short(string $message): string
    {
        $line = strtok($message, "\n") ?: $message;

        return mb_strlen($line) > 160 ? mb_substr($line, 0, 157).'…' : $line;
    }
}
