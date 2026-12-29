<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * What a page may load (Content-Security-Policy, DECISIONS 147): scripts from this site only, and inline ones only with
 * this page's own nonce, so text someone types can never run as code.
 */
final class ContentPolicy
{
    /** The header's name for the way this site runs it, or null when it is off. */
    public static function header(): ?string
    {
        return match (config('genalpha.csp')) {
            'enforce' => 'Content-Security-Policy',
            'report' => 'Content-Security-Policy-Report-Only',
            default => null,
        };
    }

    public static function value(string $nonce): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            // Widths, colours and an organisation's own palette are set in style attributes.
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' https://fonts.gstatic.com",
            "img-src 'self' data: blob:",
            "media-src 'self' blob:",
            "connect-src 'self'",
            "worker-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            'report-uri /csp-report',
        ]);
    }

    /**
     * Writes down one report, once a day for each thing that was stopped. Consent links and passes carry their secret in
     * the address, so only the first part of a page's path is kept, and only the host of what it asked for.
     */
    public static function record(Request $request): void
    {
        $report = json_decode(Str::limit($request->getContent(), 16000, ''), true)['csp-report'] ?? null;
        if (! is_array($report)) {
            return;
        }
        $text = fn (string $key): string => is_string($report[$key] ?? null) ? $report[$key] : '';
        $blocked = $text('blocked-uri');
        if (preg_match('/^about|-extension\b/', $blocked) || str_contains($text('source-file'), '-extension')) {
            return; // the visitor's own browser extension, not this site
        }
        $clean = fn (string $value): string => Str::limit(preg_replace('/[^a-z0-9.:_-]/i', '', $value), 80, '');
        $line = [
            'rule' => $clean(Str::before($text('effective-directive') ?: $text('violated-directive'), ' ')),
            'blocked' => $clean((string) (parse_url($blocked, PHP_URL_HOST) ?: Str::before($blocked, ':'))),
            'page' => '/'.$clean(explode('/', trim((string) parse_url($text('document-uri'), PHP_URL_PATH), '/'))[0]),
        ];
        // Anyone can post here: at most 50 different lines a day.
        $day = now()->format('Ymd');
        if (Cache::add("csp:$day:".sha1(implode('|', $line)), true, now()->addDay())) {
            Cache::add("csp:$day:count", 0, now()->addDay());
            if (Cache::increment("csp:$day:count") <= 50) {
                Log::warning('Content policy: a page asked for something it does not allow', $line);
            }
        }
    }
}
