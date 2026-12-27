<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $event['name'] }} hand-over report</title>
@include('pdf._fonts')
<style>
    @page { margin: 48px 52px 60px; }
    body { color: #002C3E; font-size: 12.5px; line-height: 1.3; }
    .footer { position: fixed; bottom: -36px; left: 0; right: 0; font-size: 10px; color: #56666F; }
    .logos img { height: 30px; margin-right: 18px; vertical-align: middle; }
    .logos .state { height: 40px; }
    .eyebrow { margin-top: 26px; font-size: 12px; font-weight: 600; color: #006D99; }
    h1 { margin: 2px 0 0; font-size: 32px; font-weight: 300; line-height: 1.1; }
    h2 { margin: 26px 0 8px; font-size: 18px; font-weight: 600; }
    h3 { margin: 16px 0 4px; font-size: 13.5px; font-weight: 600; }
    .lead { margin-top: 8px; color: #4A5B66; font-size: 13px; line-height: 1.35; }
    table { width: 100%; border-collapse: collapse; }
    .stats td { width: 25%; padding: 12px 14px; background: #E5F6FD; border: 4px solid #fff; }
    .stats .big { font-size: 24px; font-weight: 300; }
    .stats .small { font-size: 11px; color: #4A5B66; }
    .list td, .list th { padding: 5px 8px; border-bottom: 1px solid #E3EBEF; text-align: left; vertical-align: top; }
    .list th { font-size: 11px; font-weight: 600; color: #4A5B66; }
    .chip { display: inline-block; padding: 2px 8px; border-radius: 9px; font-size: 11px; font-weight: 600; color: #fff; }
    .green { background: #187A4F; } .amber { background: #FBB61A; color: #002C3E; } .red { background: #C0392B; }
    .line { margin: 0 0 8px; padding: 10px 14px; background: #F4F8FA; border-left: 4px solid #FBB61A; }
    .line .who { font-size: 11px; color: #4A5B66; }
    .muted { color: #56666F; }
    .avoid { page-break-inside: avoid; }
</style>
</head>
<body>
<div class="footer">{{ $event['name'] }} · hand-over report · generated {{ $generatedAt }} · no names: teams and codes only</div>

<div class="logos">
    @foreach ($logos['top'] as $logo)
    <img src="{{ $logo['src'] }}" alt="{{ $logo['alt'] }}">
    @endforeach
    @if ($logos['side'])
    <img class="state" src="{{ $logos['side']['src'] }}" alt="{{ $logos['side']['alt'] }}">
    @endif
</div>

<div class="eyebrow">{{ $event['festival'] }} · {{ $event['date_label'] }} · {{ $event['venue'] }}</div>
<h1>What the teens said: hand-over report</h1>
@if ($own)
<p class="lead">Teens aged 13 to 17 worked in teams on Kenya's online safety rules (Protect stream) and on how students should be asked before schools choose AI tools (Participate stream). This report gathers their ratings, reasons and declaration lines, by team.</p>
@else
<p class="lead">{{ $organisation }} ran {{ $event['name'] }}. This report gathers what the teams made and said, by team.</p>
@endif

<table class="stats">
    <tr>
        <td><div class="big">{{ $stats['teens'] }}</div><div class="small">Teens took part</div></td>
        <td><div class="big">{{ $stats['teams'] }}</div><div class="small">Teams</div></td>
        <td><div class="big">{{ $stats['adults'] }}</div><div class="small">Mentors, officers and judges</div></td>
        <td><div class="big">{{ $stats['lines'] }}</div><div class="small">Declaration lines</div></td>
    </tr>
</table>
@if (count($stats['counties']))
    <p class="muted">Teens by county: {{ collect($stats['counties'])->map(fn ($n, $c) => "$c $n")->implode(', ') }}.
        By age: {{ collect($stats['ages'])->map(fn ($n, $a) => "$a: $n")->implode(', ') }}.</p>
@endif

@if (count($clauses))
<h2>How teams rated the clauses</h2>
@endif
@foreach ($clauses as $c)
    <div class="avoid">
        <h3>{{ $c['label'] }}
            <span class="chip green">Green {{ $c['green'] }}</span>
            <span class="chip amber">Amber {{ $c['amber'] }}</span>
            <span class="chip red">Red {{ $c['red'] }}</span>
        </h3>
        @if (count($c['ratings']))
            <table class="list">
                <tr><th style="width: 26%">Team</th><th style="width: 12%">Colour</th><th>Why</th></tr>
                @foreach ($c['ratings'] as $r)
                    <tr><td>{{ $r['team'] }}</td><td><span class="chip {{ $r['colour'] }}">{{ ucfirst($r['colour']) }}</span></td><td>{{ $r['reason'] ?: '—' }}</td></tr>
                @endforeach
            </table>
        @else
            <p class="muted">No ratings for this clause.</p>
        @endif
    </div>
@endforeach

<h2>Lines for the children's declaration{{ $own ? ' on AI' : '' }}</h2>
@forelse ($lines as $l)
    <div class="line avoid">{{ $l['text'] }}<div class="who">{{ $l['team'] }}</div></div>
@empty
    <p class="muted">No approved lines yet.</p>
@endforelse

@if (count($results))
    <div class="avoid">
        <h2>Judging totals</h2>
        <table class="list">
            <tr><th style="width: 10%">Rank</th><th>Team</th><th style="width: 16%">Final</th><th style="width: 14%">Deck</th><th style="width: 14%">Pitch</th><th style="width: 12%">Judges</th></tr>
            @foreach ($results as $i => $r)
                <tr><td>{{ $i + 1 }}</td><td>{{ $r['team'] }}@if ($r['shortlisted'] ?? false) · pitched @endif</td><td>{{ $r['average'] }}</td><td>{{ $r['deck'] ?? '' }}</td><td>{{ $r['pitch'] ?? '—' }}</td><td>{{ $r['judges'] }}</td></tr>
            @endforeach
        </table>
    </div>
@endif

@if ($feedback['count'])
    <div class="avoid">
        <h2>What the teens thought of the day</h2>
        <p class="muted">{{ $feedback['count'] }} anonymous {{ $feedback['count'] === 1 ? 'response' : 'responses' }}, on a scale from 1 ({{ $feedback['scale'][0] }}) to 5 ({{ $feedback['scale'][4] }}).</p>
        <table class="list">
            <tr><th>Question</th><th style="width: 16%">Average</th></tr>
            @foreach ($feedback['questions'] as $q)
                <tr><td>{{ $q['text'] }}</td><td>{{ $q['average'] }} / 5</td></tr>
            @endforeach
        </table>
    </div>
    @foreach ($feedback['comments'] as $c)
        <div class="line avoid">{{ $c }}</div>
    @endforeach
@endif

<p class="muted" style="margin-top: 28px;">Teens hear back on what happened to their ideas by {{ \Illuminate\Support\Carbon::parse($event['feedback_date'])->format('j F Y') }}. Personal data held for the event is deleted on {{ \Illuminate\Support\Carbon::parse($event['data_deletion_date'])->format('j F Y') }}.</p>
</body>
</html>
