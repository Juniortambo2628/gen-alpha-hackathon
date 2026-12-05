<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Check-in sheet</title>
@include('pdf._fonts')
<style>
    @page { margin: 36px 40px 48px; }
    body { color: #002C3E; font-size: 11.5px; line-height: 1.25; }
    .footer { position: fixed; bottom: -30px; left: 0; right: 0; font-size: 9.5px; color: #56666F; }
    h1 { margin: 0; font-size: 22px; font-weight: 600; }
    .lead { margin: 4px 0 12px; color: #4A5B66; }
    h2 { margin: 16px 0 6px; font-size: 14px; font-weight: 600; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 4px 6px; border-bottom: 1px solid #E3EBEF; text-align: left; }
    th { font-size: 10px; color: #4A5B66; font-weight: 600; }
    .box { width: 12px; height: 12px; border: 1.5px solid #002C3E; display: inline-block; }
    .code { font-weight: 600; font-size: 12.5px; }
    .stop { color: #8E2318; font-weight: 600; }
    .done { color: #187A4F; }
</style>
</head>
<body>
<div class="footer">{{ $event['name'] }} · check-in sheet printed {{ $printedAt }} · codes only · keep at the desk, shred after the event</div>
<h1>Check-in sheet · {{ $event['date_label'] }}</h1>
<p class="lead">Backup for the welcome desk if the scanner or signal fails. Tick the box and write the time. Anyone marked "Do not admit" goes to the Safeguarding Lead.</p>
@foreach ($groups as $label => $rows)
    <h2>{{ $label }} ({{ count($rows) }})</h2>
    <table>
        <tr><th style="width: 14%">Code</th><th style="width: 22%">{{ $label === 'Teens' ? 'Age · county' : 'Role' }}</th><th style="width: 10%">Team</th><th>Status</th><th style="width: 7%">In</th><th style="width: 10%">Time</th></tr>
        @foreach ($rows as $r)
            <tr>
                <td class="code">{{ $r['code'] }}</td>
                <td>{{ $r['detail'] }}</td>
                <td>{{ $r['team'] ?? '' }}</td>
                <td class="{{ $r['class'] }}">{{ $r['status'] }}</td>
                <td><span class="box"></span></td>
                <td></td>
            </tr>
        @endforeach
    </table>
@endforeach
</body>
</html>
