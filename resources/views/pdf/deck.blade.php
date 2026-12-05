@php
    use App\Support\DeckPdf;
    $blank = fn ($label) => '<span class="blank">'.e($label).' …</span>';
    $txt = fn ($v, $label) => $v !== '' ? nl2br(e($v)) : $blank($label);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>GenAlpha Hackathon pitch decks</title>
@include('pdf._fonts')
<style>
    @page { margin: 0; }
    body { margin: 0; color: #002C3E; }
    .slide { position: relative; width: 720px; height: 405px; overflow: hidden; page-break-after: always; background: #fff; }
    .slide.last { page-break-after: auto; }
    .slide.dark { background: #002C3E; color: #fff; }
    .pad { position: absolute; left: 36px; right: 36px; top: 32px; bottom: 28px; }
    .head { font-size: 12px; font-weight: 600; letter-spacing: 1.4px; text-transform: uppercase; color: #006D99; }
    .dark .head { color: #FBB61A; }
    .bar { margin-top: 6px; width: 50px; height: 3px; background: #FBB61A; border-radius: 2px; }
    .icon { position: absolute; right: 0; top: -4px; width: 42px; height: 42px; }
    .body { position: absolute; left: 0; right: 0; top: 64px; bottom: 30px; }
    .foot { position: absolute; left: 36px; right: 36px; top: 372px; font-size: 10.5px; color: #5B7480; }
    .dark .foot { color: #B9CED7; }
    .foot .r { position: absolute; right: 0; top: 0; }
    .blank { font-style: italic; color: #8AA4AF; }
    .box { background: #F3F7F9; border-radius: 12px; padding: 14px 16px; vertical-align: top; }
    .label { font-size: 12px; font-weight: 600; color: #006D99; }
    .pill { display: inline-block; background: #E5F6FD; color: #004E6E; font-weight: 600; font-size: 14px; padding: 5px 14px; border-radius: 14px; }
    .quote { margin-top: 18px; border-left: 6px solid #FBB61A; padding-left: 20px; line-height: 1.25; }
    .num { display: block; width: 34px; height: 26px; padding-top: 6px; text-align: center; border-radius: 17px; background: #FBB61A; color: #002C3E; font-weight: 700; font-size: 17px; line-height: 1; }
    table.grid { width: 100%; border-collapse: separate; border-spacing: 14px 0; margin-left: -14px; }
    .cover { position: absolute; left: 36px; right: 36px; top: 120px; }
</style>
</head>
<body>
@foreach ($decks as $di => $deck)
    @foreach ($deck['slides'] as $si => $s)
        @php
            $step = $s['step']; $v = $s['values']; $fields = $step['fields'];
            $last = $di === count($decks) - 1 && $si === count($deck['slides']) - 1;
            $label = fn ($k) => collect($fields)->firstWhere('key', $k)['label'] ?? $k;
            $first = $fields[0]['key'] ?? null;
        @endphp
        <div class="slide {{ $s['dark'] ? 'dark' : '' }} {{ $last ? 'last' : '' }}">
            <div class="pad">
                <div class="head">{{ $step['title'] }}</div>
                <div class="bar"></div>
                @if ($s['icon'])<img class="icon" src="{{ $s['icon'] }}" alt="">@endif

                <div class="body">
                @switch($step['slide'])
                    @case('title')
                        <div style="margin-top: 40px; font-size: 14px; color: #B9CED7;">GenAlpha Hackathon · {{ $deck['team']['label'] }}</div>
                        <div style="margin-top: 8px; font-size: 50px; font-weight: 700; line-height: 1.05;">{!! $txt($v[$first] ?? '', $label($first)) !!}</div>
                        <div style="margin-top: 14px; font-size: 16px; font-weight: 600; color: #FBB61A;">{{ $deck['template']['label'] }}</div>
                        @break
                    @case('quote')
                        @php $pick = collect($fields)->first(fn ($f) => $f['kind'] !== 'text'); $text = collect($fields)->firstWhere('kind', 'text'); @endphp
                        <div style="margin-top: 30px;">
                            @if ($pick)<span class="pill">{!! $txt($v[$pick['key']], $pick['label']) !!}</span>@endif
                            @if ($text)<div class="quote" style="font-size: {{ DeckPdf::size($v[$text['key']], [32, 27, 22, 18]) }}px;">{!! $txt($v[$text['key']], $text['label']) !!}</div>@endif
                        </div>
                        @break
                    @case('pair')
                        <table class="grid" style="margin-top: 40px;"><tr>
                            @foreach (array_slice($fields, 0, 2) as $f)
                                <td class="box" style="width: 50%; height: 170px;">
                                    <div class="label">{{ $f['label'] }}</div>
                                    <div style="margin-top: 8px; line-height: 1.25; font-size: {{ DeckPdf::size($v[$f['key']], [25, 21, 18, 15]) }}px;">{!! $txt($v[$f['key']], $f['label']) !!}</div>
                                </td>
                            @endforeach
                        </tr></table>
                        @break
                    @case('statement')
                        <div style="margin-top: 50px; font-weight: 600; line-height: 1.2; font-size: {{ DeckPdf::size($v[$first] ?? '', [38, 31, 25, 21]) }}px;">{!! $txt($v[$first] ?? '', $label($first)) !!}</div>
                        @break
                    @case('steps')
                        <table class="grid" style="margin-top: 36px;"><tr>
                            @foreach ($fields as $i => $f)
                                <td class="box" style="width: 33%; height: 180px;">
                                    <div class="num">{{ $i + 1 }}</div>
                                    <div class="label" style="margin-top: 8px;">{{ $f['label'] }}</div>
                                    <div style="margin-top: 6px; line-height: 1.25; font-size: {{ DeckPdf::size($v[$f['key']], [19, 17, 14, 13]) }}px;">{!! $txt($v[$f['key']], $f['label']) !!}</div>
                                </td>
                            @endforeach
                        </tr></table>
                        @break
                    @case('impact')
                        @php $main = $fields[0]; $rest = array_slice($fields, 1); @endphp
                        <div style="margin-top: 22px; font-weight: 600; line-height: 1.2; font-size: {{ DeckPdf::size($v[$main['key']], [29, 25, 20, 17]) }}px;">{!! $txt($v[$main['key']], $main['label']) !!}</div>
                        <table class="grid" style="margin-top: 18px;"><tr>
                            @foreach ($rest as $f)
                                <td class="box" style="width: 50%;">
                                    <div class="label">{{ $f['label'] }}</div>
                                    <div style="margin-top: 6px; line-height: 1.25; font-size: {{ DeckPdf::size($v[$f['key']], [18, 16, 14, 12]) }}px;">{!! $txt($v[$f['key']], $f['label']) !!}</div>
                                </td>
                            @endforeach
                        </tr></table>
                        @break
                    @default
                        <div style="margin-top: 36px; font-size: 17px; font-weight: 600; color: #FBB61A;">We ask that…</div>
                        @php $line = preg_replace('/^(\[Sample\]\s*)?we ask that\s*/i', '$1', $v[$first] ?? ''); @endphp
                        <div style="margin-top: 10px; font-weight: 600; line-height: 1.2; font-size: {{ DeckPdf::size($line, [35, 29, 24, 20]) }}px;">{!! $txt($line, $label($first)) !!}</div>
                @endswitch
                </div>


            </div>
            <div class="foot">
                    {{ $deck['title'] ? $deck['title'].' · ' : '' }}{{ $deck['team']['label'] }}
                    <span class="r">{{ $s['n'] }} / {{ count($deck['slides']) }}</span>
                </div>
        </div>
    @endforeach
@endforeach
</body>
</html>
