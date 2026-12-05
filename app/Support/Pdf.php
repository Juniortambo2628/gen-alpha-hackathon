<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Barryvdh\DomPDF\PDF as Document;
use Illuminate\Support\Facades\File;

/** Renders a Blade view to PDF with the site's typeface (IBM Plex Sans, bundled in resources/fonts). */
class Pdf
{
    public static function view(string $view, array $data = [], string $orientation = 'portrait'): Document
    {
        $fontCache = storage_path('fonts');
        File::ensureDirectoryExists($fontCache);

        return DomPdf::setOption([
            'font_dir' => $fontCache,
            'font_cache' => $fontCache,
            'chroot' => [base_path(), realpath(storage_path()) ?: storage_path()],
            'default_font' => 'plex',
            'is_remote_enabled' => false,
            'is_php_enabled' => false,
            'dpi' => 96,
        ])->loadView($view, $data)->setPaper('a4', $orientation);
    }

    /** An image under public/ as a data URI, so dompdf never touches the network or the filesystem paths. */
    public static function image(string $publicPath): string
    {
        $path = public_path($publicPath);
        $mime = str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode((string) @file_get_contents($path));
    }
}
