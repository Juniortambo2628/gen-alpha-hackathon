<!DOCTYPE html>
<html lang="{{ ['sw' => 'sw-KE', 'fr' => 'fr'][app()->getLocale()] ?? 'en-KE' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php($brand = \App\Support\Brand::current())
    @include('partials.link-preview', ['preview' => \App\Support\LinkPreview::forPage($page)])
    <meta name="theme-color" content="{{ $brand['accent'] }}">
    <link rel="icon" type="image/png" href="{{ $brand['favicon'] }}">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@200;300;400;500;600;700&family=Ubuntu:wght@400;500;700&display=swap" rel="stylesheet">
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        // Display settings saved on this device: applied before the page draws, so there is no flash.
        try { var d = JSON.parse(localStorage.getItem('ga-display') || '{}'); if (d.large) document.documentElement.classList.add('large-text'); if (d.contrast) document.documentElement.classList.add('high-contrast'); } catch (e) {}
    </script>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    @if ($brand['css'])
        {{-- The organisation's own colours (DECISIONS 121), after the stylesheet so they win. --}}
        <style>{!! $brand['css'] !!}</style>
    @endif
    @inertiaHead
</head>
<body class="font-sans text-body bg-paper antialiased">
    @inertia
</body>
</html>
