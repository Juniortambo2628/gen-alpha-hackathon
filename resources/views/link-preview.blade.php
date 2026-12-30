{{-- An event's link as an app that draws its preview reads it (App\Support\LinkPreview::forLink). People are sent on to the page. --}}
<!DOCTYPE html>
<html lang="{{ ['sw' => 'sw-KE', 'fr' => 'fr'][app()->getLocale()] ?? 'en-KE' }}">
<head>
    <meta charset="utf-8">
    @include('partials.link-preview')
</head>
<body>
    <h1>{{ $preview['title'] }}</h1>
    <p>{{ $preview['description'] }}</p>
</body>
</html>
