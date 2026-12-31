{{-- What a shared link shows (App\Support\LinkPreview). `data-inertia` lets the page's own <Head> replace the two it also writes. --}}
<title data-inertia>{{ $preview['title'] }}</title>
@if ($preview['description'] !== '')
    <meta name="description" content="{{ $preview['description'] }}" data-inertia>
    <meta property="og:description" content="{{ $preview['description'] }}">
@endif
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ $preview['site'] }}">
<meta property="og:title" content="{{ $preview['title'] }}">
<meta property="og:locale" content="{{ ['sw' => 'sw_KE', 'fr' => 'fr_FR'][app()->getLocale()] ?? 'en_KE' }}">
<meta property="og:image" content="{{ $preview['image'] }}">
@if ($preview['large'])
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
@endif
<meta name="twitter:card" content="{{ $preview['large'] ? 'summary_large_image' : 'summary' }}">
@if ($preview['url'])
    <meta property="og:url" content="{{ $preview['url'] }}">
@endif
