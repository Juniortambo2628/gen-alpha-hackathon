<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Pass cards</title>
@include('pdf._fonts')
<style>
    @page { margin: 28px 30px; }
    body { color: #002C3E; }
    table { width: 100%; border-collapse: collapse; }
    td { width: 50%; height: 178px; border: 1px dashed #9FB4BE; padding: 12px 14px; vertical-align: top; }
    .event { font-size: 10px; color: #4A5B66; }
    .code { margin-top: 4px; font-size: 30px; font-weight: 700; letter-spacing: 1px; }
    .team { font-size: 13px; font-weight: 600; color: #006D99; }
    .how { margin-top: 8px; font-size: 10.5px; line-height: 1.35; }
    .qr { width: 132px; height: 132px; }
</style>
</head>
<body>
{{-- Codes only, never a name (DECISIONS 95). Cut along the dashed lines. --}}
@foreach (array_chunk($cards, 8) as $page)
    <table @if (! $loop->last) style="page-break-after: always;" @endif>
        @foreach (array_chunk($page, 2) as $row)
            <tr>
                @foreach ($row as $c)
                    <td>
                        <table style="border-collapse: collapse;"><tr>
                            <td style="border: 0; padding: 0; height: auto; width: 58%;">
                                <div class="event">{{ $event['name'] }} · your pass</div>
                                <div class="code">{{ $c['code'] }}</div>
                                @if ($c['team'])<div class="team">{{ $c['team'] }}</div>@endif
                                <div class="how">Scan the code with your phone camera. It opens your pass: tap <strong>Open My Team's Workspace</strong> to join your team. Keep this card: you need it to vote and give feedback.</div>
                            </td>
                            <td style="border: 0; padding: 0; height: auto; width: 42%; text-align: right;"><img class="qr" src="{{ $c['qr'] }}" alt="QR code for pass {{ $c['code'] }}"></td>
                        </tr></table>
                    </td>
                @endforeach
                @if (count($row) === 1)<td style="border: 0;"></td>@endif
            </tr>
        @endforeach
    </table>
@endforeach
</body>
</html>
