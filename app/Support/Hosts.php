<?php

namespace App\Support;

use App\Models\Organisation;

/**
 * Which organisation a web address belongs to (ROADMAP-V5 B2 stage 4, DECISIONS 124): {slug}.{base domain}, or an
 * organisation's own domain once its DNS has been checked. Any other address (the install's own) belongs to none, and
 * works as before.
 */
final class Hosts
{
    /** The DNS record that proves a domain is the organisation's: a TXT record at _hatua.{domain}. */
    public const TXT_PREFIX = '_hatua.';

    private static array $cache = [];

    public static function organisation(string $host): ?Organisation
    {
        $host = self::normalise($host);
        if ($host === '') {
            return null;
        }
        if (array_key_exists($host, self::$cache)) {
            return self::$cache[$host];
        }
        $base = config('hatua.base_domain');
        if ($base && str_ends_with($host, '.'.$base)) {
            $sub = substr($host, 0, -strlen('.'.$base));
            $org = str_contains($sub, '.') ? null : Organisation::query()->where('slug', $sub)->first();
        } else {
            $org = Organisation::query()->where('domain', $host)->whereNotNull('domain_verified_at')->first();
        }

        return self::$cache[$host] = $org;
    }

    /** The install's own addresses: its APP_URL host and the base domain. */
    public static function isInstall(string $host): bool
    {
        $host = self::normalise($host);

        return in_array($host, array_filter([self::normalise((string) parse_url((string) config('app.url'), PHP_URL_HOST)), config('hatua.base_domain')]), true);
    }

    public static function normalise(string $host): string
    {
        return strtolower(rtrim(trim($host), '.'));
    }

    public static function forget(): void
    {
        self::$cache = [];
    }
}
