<?php

// Copy of okjt/laravel-kit 0.28 (Okjt\Kit\Health, OKJT#91). Delete when GenAlpha adopts laravel-kit (DECISIONS 86).

namespace App\Health;

/**
 * One health check's answer: ok, warning (works, but someone should look) or
 * error (broken). A check returns one of these, or something Health::run()
 * reads as one: true/false, a string (ok, with that message), or an array
 * with status and message. A check that throws is an error.
 */
final class Check
{
    public const STATUSES = ['ok', 'warning', 'error'];

    private function __construct(public readonly string $status, public readonly string $message) {}

    public static function ok(string $message = 'Working'): self
    {
        return new self('ok', $message);
    }

    public static function warning(string $message): self
    {
        return new self('warning', $message);
    }

    public static function error(string $message): self
    {
        return new self('error', $message);
    }

    /** Reads whatever a check returned. */
    public static function from(mixed $result): self
    {
        return match (true) {
            $result instanceof self => $result,
            $result === true, $result === null => self::ok(),
            $result === false => self::error('Failed'),
            is_string($result) => self::ok($result),
            is_array($result) => in_array($result['status'] ?? null, self::STATUSES, true)
                ? new self($result['status'], (string) ($result['message'] ?? ''))
                : self::error('The check gave no status'),
            default => self::error('The check gave no answer the kit understands'),
        };
    }
}
