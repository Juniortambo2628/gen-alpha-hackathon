<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Support\Brand;
use Illuminate\Http\JsonResponse;

/**
 * The installable app's manifest, in the organisation's name and colours (DECISIONS 121). The icons stay ours unless
 * the organisation gave a tab icon, which is then offered as well.
 */
class ManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $brand = Brand::current();
        $name = rescue(fn () => Event::current()->setting('name'), null, false) ?: $brand['name'];
        $icons = [
            ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
            ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ['src' => '/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ];
        if ($brand['favicon'] !== '/brand/favicon.png') {
            // Their square icon (or the Hatua site's) replaces Toto Tech Fest's, so the installed app shows their brand.
            $icons = [['src' => $brand['favicon'], 'sizes' => 'any', 'type' => 'image/png']];
        }

        return response()->json([
            'name' => $name,
            'short_name' => mb_strimwidth($name, 0, 24, '…'),
            'description' => $name.': the team workspace, pass and check-in.',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#F4F8FA',
            'theme_color' => $brand['ink'],
            'icons' => $icons,
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
