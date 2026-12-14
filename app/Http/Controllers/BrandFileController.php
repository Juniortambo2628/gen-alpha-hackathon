<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * An organisation's uploaded logo or favicon (DECISIONS 121). Public, like any logo. The name carries a hash of the
 * file, so a browser may keep it for a year: a new upload gets a new name.
 */
class BrandFileController extends Controller
{
    public const NAME = '(logo|logo_dark|favicon|partner)-[a-f0-9]{16}\.(png|jpg|webp)';

    public function show(Organisation $organisation, string $name): BinaryFileResponse
    {
        // Only files the organisation's brand or partner list names (DECISIONS 121, 122).
        $partners = array_column((array) ($organisation->profile['partners'] ?? []), 'file');
        abort_unless(in_array($name, array_merge(array_values((array) $organisation->brand), $partners), true), 404);
        $path = "brand/{$organisation->id}/{$name}";
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($name, PATHINFO_EXTENSION)],
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
