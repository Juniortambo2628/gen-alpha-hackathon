<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Certificate {{ $code }}</title>
@include('pdf._fonts')
<style>
    @page { margin: 0; size: 1123px 794px; }
    html, body { margin: 0; padding: 0; color: #002C3E; background: #F4F8FA; }
    .frame { position: absolute; top: 30px; left: 30px; width: 1059px; height: 730px; background: #fff; border: 2px solid #002C3E; border-radius: 28px; overflow: hidden; }
    .band { position: absolute; top: 0; left: 0; width: 22px; height: 730px; background: #FBB61A; }
    .inner { position: absolute; top: 46px; left: 82px; width: 920px; }
    .logos img { height: 40px; margin-right: 22px; vertical-align: middle; }
    .eyebrow { margin-top: 48px; font-size: 15px; font-weight: 600; color: #006D99; }
    h1 { margin: 6px 0 0; font-size: 48px; font-weight: 300; line-height: 1.1; }
    .presented { margin-top: 34px; font-size: 16px; color: #4A5B66; }
    .name { margin-top: 2px; font-size: 58px; font-weight: 600; line-height: 1.1; }
    .rule { margin-top: 14px; width: 120px; height: 5px; background: #FBB61A; }
    .body { margin-top: 24px; font-size: 18px; line-height: 1.35; width: 680px; }
    .foot { position: absolute; left: 82px; top: 610px; width: 920px; }
    .foot td { vertical-align: bottom; font-size: 13px; color: #4A5B66; line-height: 1.35; }
    .foot img { height: 56px; }
    .foot .badges { display: inline-block; margin-bottom: 6px; font-size: 16px; color: #002C3E; }
    .foot .badges strong { color: #002C3E; }
</style>
</head>
<body>
<div class="frame">
    <div class="band"></div>
    <div class="inner">
        <div class="logos">
            @forelse ($logos['top'] as $logo)
            <img src="{{ $logo['src'] }}" alt="{{ $logo['alt'] }}">
            @empty
            <strong style="font-size: 20px;">{{ $organisation }}</strong>
            @endforelse
        </div>
        <div class="eyebrow">{{ $event['festival'] }} · {{ $event['date_label'] }}</div>
        <h1>Certificate of Participation</h1>
        <div class="presented">Presented to</div>
        <div class="name">{{ $firstName }}</div>
        <div class="rule"></div>
        <div class="body">
            for taking part in {{ $own ? 'the ' : '' }}{{ $event['name'] }}{{ $teamLabel ? ' '.$teamLabel : '' }}, at {{ $event['venue'] }}.
            @if ($own)
            {{ $firstName }} worked with their team on how the law should protect and include children online, and helped shape ideas handed to the State Department for Children Services.
            @else
            {{ $firstName }} worked with their team on an idea of their own, and helped build and present it.
            @endif
        </div>
    </div>
    <table class="foot" cellspacing="0" cellpadding="0">
        <tr>
            <td>
                @if (! empty($badges))
                    <span class="badges">Team badges: <strong>{{ implode(' · ', $badges) }}</strong></span><br>
                @endif
                Pass {{ $code }} · {{ $event['festival_long'] }}
            </td>
            <td style="text-align: right;">@if ($logos['side'])<img src="{{ $logos['side']['src'] }}" alt="{{ $logos['side']['alt'] }}">@else{{ $organisation }}@endif</td>
        </tr>
    </table>
</div>
</body>
</html>
