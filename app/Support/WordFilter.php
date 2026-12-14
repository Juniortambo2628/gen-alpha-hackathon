<?php

namespace App\Support;

/**
 * Flags (never blocks) text an organiser should look at before it is shown beyond the team:
 * possible names, phone numbers, emails, links, social handles and bad words.
 */
class WordFilter
{
    private const ALLOWED_CAPITALS = [
        'I', 'Kenya', 'Kenyan', 'Kenyans', 'Nairobi', 'Africa', 'African', 'AI', 'Bill', 'Clause', 'Clauses', 'Act', 'Parliament',
        'Government', 'State', 'Department', 'Children', 'Services', 'Online', 'Safety', 'Internet', 'English', 'Kiswahili',
        'Swahili', 'God', 'Google', 'UNESCO', 'Protect', 'Participate', 'GenAlpha', 'Toto', 'Tech', 'Fest', 'Hackathon', 'Team', 'Monday', 'Tuesday', 'Wednesday',
        'Thursday', 'Friday', 'Saturday', 'Sunday', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August',
        'September', 'October', 'November', 'December', 'OK', 'Ok', 'County', 'Assembly', 'Wi-Fi', 'WiFi', 'App', 'Apps',
    ];

    /** @return list<string> flag keys: name, phone, email, link, handle, word */
    public static function flags(string $text): array
    {
        $flags = [];
        if (preg_match('/(?:\+?\d[\s\-.]?){7,}/', $text)) {
            $flags[] = 'phone';
        }
        if (preg_match('/[^\s@]+@[^\s@]+\.[a-z]{2,}/i', $text)) {
            $flags[] = 'email';
        }
        if (preg_match('/https?:\/\/|www\.|\b[a-z0-9-]+\.(com|co\.ke|ke|org|net|io)\b/i', $text)) {
            $flags[] = 'link';
        }
        if (preg_match('/(^|\s)@\w{2,}/', $text)) {
            $flags[] = 'handle';
        }
        $words = config('workspace.flag_words', []);
        if ($words && preg_match('/\b('.implode('|', array_map(fn ($w) => preg_quote($w, '/'), $words)).')\b/i', $text)) {
            $flags[] = 'word';
        }
        if (self::hasPossibleName($text)) {
            $flags[] = 'name';
        }

        return $flags;
    }

    /** A capitalised word that doesn't start a sentence and isn't a known place, acronym or term. */
    private static function hasPossibleName(string $text): bool
    {
        $sentences = preg_split('/(?<=[.!?:;])\s+|\n+/', $text) ?: [];
        foreach ($sentences as $sentence) {
            $words = preg_split('/\s+/', trim($sentence)) ?: [];
            foreach (array_slice($words, 1) as $w) {
                $w = trim($w, "\"'()[],.!?:;-");
                if ($w === '' || ! preg_match('/^\p{Lu}\p{Ll}+$/u', $w)) {
                    continue; // lower case, ALL CAPS or digits
                }
                if (! in_array($w, self::ALLOWED_CAPITALS, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    public const LABELS = [
        'name' => 'Possible name',
        'phone' => 'Phone number',
        'email' => 'Email',
        'link' => 'Web link',
        'handle' => 'Social handle',
        'word' => 'Word to check',
    ];
}
