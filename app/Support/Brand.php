<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Organisation;
use Throwable;

/**
 * An organisation's brand (ROADMAP-V5 B2, DECISIONS 121): two colours, two logos and a favicon. The rest of the
 * palette is worked out from the two colours, and a pair of colours that people could not read is refused, so every
 * organisation's pages pass the same contrast checks as ours. Anything not set is the install's own brand.
 */
final class Brand
{
    /** The colours compiled into the stylesheet (okjt.config.js): any others are written into the page. */
    public const STYLESHEET = ['ink' => '#0A2B5C', 'accent' => '#0563C0'];

    /** Our gold, written into several pages over the brand colours (headline words, eyebrows on dark panels). */
    public const GOLD = '#FBB61A';

    /** Uploaded files: what each is for. */
    public const FILES = [
        'logo' => 'Logo for light backgrounds',
        'logo_dark' => 'Logo for dark backgrounds',
        'favicon' => 'Browser tab icon',
    ];

    private static array $cache = [];

    /** The install's own brand (config/hatua.php): what an organisation that set nothing shows. */
    public static function defaults(): array
    {
        return config('hatua.brands.'.config('hatua.install'));
    }

    /** The brand of the event this request is about (its organisation's), safe to call from any page. */
    public static function current(): array
    {
        try {
            return self::of(Event::current()->organisation);
        } catch (Throwable) {
            return self::of(null);
        }
    }

    /** @return array{name: string, ink: string, accent: string, logo: string, logoDark: string, favicon: string, custom: bool, css: ?string} */
    public static function of(?Organisation $org): array
    {
        $key = config('hatua.install').':'.$org?->id.':'.$org?->updated_at?->timestamp;
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }
        $set = $org?->brand ?? [];
        $defaults = self::defaults();
        $file = fn (string $k) => isset($set[$k]) ? route('brand.file', ['organisation' => $org->slug, 'name' => $set[$k]], false) : $defaults[$k];
        $ink = $set['ink'] ?? $defaults['ink'];
        $accent = $set['accent'] ?? $defaults['accent'];
        $custom = isset($set['ink']) || isset($set['accent']);
        $restyled = strtoupper($ink) !== self::STYLESHEET['ink'] || strtoupper($accent) !== self::STYLESHEET['accent'];

        return self::$cache[$key] = [
            'name' => $org?->name ?? (string) config('hatua.organisation.name'),
            'ink' => $ink,
            'accent' => $accent,
            'logo' => $file('logo'),
            // One logo is enough: the light one is used on dark backgrounds too, on a white plate.
            'logoDark' => isset($set['logo_dark']) || ! isset($set['logo']) ? $file('logo_dark') : $file('logo'),
            'logoDarkPlate' => ! isset($set['logo_dark']) && isset($set['logo']),
            'favicon' => $file('favicon'),
            // The install's logo is named in its config (Toto Tech Fest, Hatua); an organisation's after the organisation.
            'logoAlt' => isset($set['logo']) || isset($set['logo_dark']) ? ($org?->name ?? '') : $defaults['alt'],
            'custom' => $custom,
            // The stylesheet's colours need nothing more; any others (an organisation's, the Hatua site's) are written in.
            'css' => $restyled ? self::css(self::palette($ink, $accent)) : null,
        ];
    }

    /**
     * The theme's colours worked out from the two an organisation picks: the dark brand colour (headings, dark
     * buttons and panels) and the accent (links, highlights). Mixed in sRGB with white or black.
     *
     * @return array<string, string> theme variable => #rrggbb
     */
    public static function palette(string $ink, string $accent): array
    {
        return [
            'ink' => strtoupper($ink),
            'ink-deep' => self::mix($ink, '#000000', 0.3),
            'action' => strtoupper($ink),
            'panel' => strtoupper($ink),
            'accent' => strtoupper($accent),
            'accent-strong' => self::mix($accent, '#000000', 0.25),
            'accent-dark' => self::mix($accent, '#000000', 0.35),
            'accent-soft' => self::mix($accent, '#FFFFFF', 0.1),
            'tint' => self::mix($accent, '#FFFFFF', 0.9),
            // Labels on the dark panels (ours is a sky blue): the accent, lightened until it reads on the dark colour.
            'sky' => self::lightOn($accent, $ink),
        ];
    }

    /** $colour mixed with white, a step at a time, until it reads as small text on $background. */
    private static function lightOn(string $colour, string $background): string
    {
        for ($t = 0.3; $t < 1; $t += 0.05) {
            $light = self::mix($colour, '#FFFFFF', $t);
            if (self::contrast($light, $background) >= 4.5) {
                return $light;
            }
        }

        return '#FFFFFF';
    }

    /**
     * Each place the two colours meet text, with the contrast it needs (WCAG 2.1 AA): what fails is refused.
     *
     * @return list<string> what fails, in words an organiser can act on
     */
    public static function problems(string $ink, string $accent): array
    {
        $p = self::palette($ink, $accent);
        $pairs = [
            ['White text on the dark brand colour (buttons, panels)', '#FFFFFF', $p['ink'], 4.5],
            ['The dark brand colour as text on white (headings)', $p['ink'], '#FFFFFF', 4.5],
            ['Links in the accent colour on white', $p['accent'], '#FFFFFF', 4.5],
            ['Links in the accent colour on its tinted panels', $p['accent'], $p['tint'], 4.5],
            ['White text on the accent colour (banners)', '#FFFFFF', $p['accent'], 4.5],
            // Our gold and pale grey-blue are written into some pages over the brand colours.
            ['Gold highlights on the dark brand colour', self::GOLD, $p['ink'], 4.5],
            ['Pale secondary text on the dark brand colour', '#B9CED7', $p['ink'], 4.5],
            ['The gold headline word on the accent colour (large text)', self::GOLD, $p['accent'], 3],
        ];
        $out = [];
        foreach ($pairs as [$label, $fg, $bg, $need]) {
            $ratio = self::contrast($fg, $bg);
            if ($ratio < $need) {
                $out[] = sprintf('%s: contrast %.1f to 1, needs %.1f', $label, floor($ratio * 10) / 10, $need);
            }
        }

        return $out;
    }

    public static function css(array $palette): string
    {
        return ':root{'.collect($palette)->map(fn ($hex, $name) => "--color-{$name}:{$hex};")->implode('').'}';
    }

    public static function contrast(string $a, string $b): float
    {
        [$l1, $l2] = [self::luminance($a), self::luminance($b)];

        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function (int $c) {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /** $a moved $t of the way towards $b. */
    private static function mix(string $a, string $b, float $t): string
    {
        $x = self::rgb($a);
        $y = self::rgb($b);

        return sprintf('#%02X%02X%02X', ...array_map(fn ($i) => (int) round($x[$i] + ($y[$i] - $x[$i]) * $t), [0, 1, 2]));
    }

    /** @return array{int, int, int} */
    private static function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    /** For tests and after a save: forget what this request worked out. */
    public static function forget(): void
    {
        self::$cache = [];
    }
}
