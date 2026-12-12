<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>The Toto Tech Fest Children's Declaration on AI</title>
@include('pdf._fonts')
<style>
    @page { margin: 56px 64px; }
    body { color: #002C3E; font-size: 15px; line-height: 1.45; }
    .eyebrow { font-size: 12px; font-weight: 600; color: #006D99; }
    h1 { margin: 6px 0 0; font-size: 34px; font-weight: 300; line-height: 1.15; }
    .rule { margin-top: 14px; width: 110px; height: 5px; background: #FBB61A; }
    .intro { margin-top: 18px; color: #4A5B66; }
    ol { margin: 22px 0 0; padding-left: 26px; }
    li { margin-bottom: 13px; font-size: 17px; }
    .team { font-size: 12px; color: #4A5B66; }
    .foot { position: absolute; bottom: 0; left: 0; right: 0; font-size: 11px; color: #4A5B66; border-top: 1px solid #DCE7EC; padding-top: 8px; }
</style>
</head>
<body>
    <div class="eyebrow">{{ $event['name'] ?? 'Toto Tech Fest Hackathon' }} · {{ $event['date_label'] ?? '' }} · {{ $event['venue'] ?? '' }}</div>
    <h1>The Toto Tech Fest Children's Declaration on AI</h1>
    <div class="rule"></div>
    <p class="intro">Written by the teams and chosen by the room: every checked-in participant had three votes. These are the lines they ranked highest.</p>
    @if (count($lines))
        <ol>
            @foreach ($lines as $line)
                <li>{{ $line['text'] }}<br><span class="team">{{ $line['team'] }}@if ($line['votes']) · {{ $line['votes'] }} {{ $line['votes'] === 1 ? 'vote' : 'votes' }}@endif</span></li>
            @endforeach
        </ol>
    @else
        <p class="intro"><em>No lines have been approved yet.</em></p>
    @endif
    <div class="foot">{{ $voters }} {{ $voters === 1 ? 'participant' : 'participants' }} voted. Teams are shown by number only; no child is named. Lines marked [Sample] are demo data.</div>
</body>
</html>
