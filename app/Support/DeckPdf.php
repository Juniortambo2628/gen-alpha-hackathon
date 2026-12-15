<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Team;
use App\Services\Deck;
use Barryvdh\DomPDF\PDF as Document;
use Illuminate\Support\Collection;

/** Decks as PDF: one 16:9 page per slide, the same layouts as the screen renderer. No names, teams only. */
class DeckPdf
{
    /** @param  Collection<int, Team>  $teams */
    public static function make(Collection $teams): Document
    {
        $decks = $teams->map(fn ($t) => self::prepare(Deck::full($t)))->all();

        $event = $teams->first()?->ownEvent() ?? Event::current();

        return Pdf::view('pdf.deck', ['decks' => $decks, 'eventName' => $event->name, 'generatedAt' => now()->format('j M Y, H:i')])
            ->setPaper([0, 0, 540, 303.75]); // 16:9: the 720 × 405 px slide at 96 dpi
    }

    /** Raw PDF bytes, for the export zip. */
    public static function output(Collection $teams): string
    {
        return self::make($teams)->output();
    }

    private static function prepare(array $deck): array
    {
        $answers = json_decode(json_encode($deck['answers']), true) ?: [];
        $slides = [];
        foreach ($deck['template']['steps'] as $i => $step) {
            $values = [];
            foreach ($step['fields'] as $f) {
                $values[$f['key']] = trim((string) ($answers[$step['key']][$f['key']]['value'] ?? ''));
            }
            $icon = $answers[$step['key']][Deck::ICON_FIELD]['value'] ?? null;
            $proto = null;
            if ($step['slide'] === 'prototype') {
                $app = json_decode($values['app'] ?? '', true) ?: [];
                $colour = config('decks.prototype.themes.'.($app['theme'] ?? 'ocean').'.color', '#006D99');
                $screens = [];
                foreach ($step['fields'] as $f) {
                    if (($f['kind'] ?? '') === 'screen' && ($sc = json_decode($values[$f['key']] ?? '', true))) {
                        $sc['blocks'] = array_map(fn ($b) => [...$b, 'img' => isset($b['icon']) ? self::icon($b['icon'], $colour) : null], $sc['blocks'] ?? []);
                        $screens[] = $sc;
                    }
                }
                $proto = ['app' => $app, 'colour' => $colour, 'logo' => self::icon($app['logo'] ?? 'smartphone', '#FFFFFF'),
                    'screens' => $screens, 'persona' => $deck['team']['persona'] ?? null];
            }
            $slides[] = [
                'proto' => $proto,
                'n' => $i + 1,
                'step' => $step,
                'values' => $values,
                'dark' => in_array($step['slide'], ['title', 'line'], true),
                'icon' => $icon ? self::icon($icon, in_array($step['slide'], ['title', 'line'], true) ? '#FBB61A' : '#006D99') : null,
            ];
        }

        return [...$deck, 'slides' => $slides];
    }

    /** A bundled lucide icon (resources/icons) as a coloured SVG data URI. */
    public static function icon(string $name, string $colour): ?string
    {
        if (! in_array($name, Deck::icons(), true)) {
            return null;
        }
        $svg = @file_get_contents(resource_path("icons/$name.svg"));

        return $svg ? 'data:image/svg+xml;base64,'.base64_encode(str_replace('currentColor', $colour, $svg)) : null;
    }

    /** Smaller type for longer answers, as on screen. */
    public static function size(string $text, array $sizes): int
    {
        $n = mb_strlen($text);

        return $n > 220 ? $sizes[3] : ($n > 140 ? $sizes[2] : ($n > 70 ? $sizes[1] : $sizes[0]));
    }
}
