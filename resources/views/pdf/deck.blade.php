@php
    use App\Support\DeckPdf;
    $blank = fn ($label) => '<span class="blank">'.e($label).' …</span>';
    $txt = fn ($v, $label) => $v !== '' ? nl2br(e($v)) : $blank($label);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $eventName ?? 'Hackathon' }} pitch decks</title>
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
                        <div style="margin-top: 40px; font-size: 14px; color: #B9CED7;">{{ $eventName ?? 'Hackathon' }} · {{ $deck['team']['label'] }}</div>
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
                    @case('prototype')
                        {{-- The team's app: its identity, its user, and up to three screens (Slide.jsx → PrototypeSlide). --}}
                        @php $p = $s['proto']; $c = $p['colour']; @endphp
                        <table style="width: 648px; table-layout: fixed; border-collapse: collapse;"><tr>
                            <td style="width: 172px; vertical-align: top; padding-right: 14px;">
                                <table style="border-collapse: collapse;"><tr>
                                    <td style="width: 34px; height: 34px; background: {{ $c }}; border-radius: 9px; text-align: center; vertical-align: middle;">
                                        @if ($p['logo'])<img src="{{ $p['logo'] }}" style="width: 22px; height: 22px;" alt="">@endif
                                    </td>
                                    <td style="padding-left: 8px; vertical-align: middle;">
                                        <div style="font-size: 15px; font-weight: 700; line-height: 1.1;">{{ ($p['app']['name'] ?? '') ?: 'Our app' }}</div>
                                        <div style="font-size: 9px; color: #5B7480;">{{ $p['app']['type'] ?? '' }}</div>
                                    </td>
                                </tr></table>
                                <div style="margin-top: 12px; font-size: 9px; font-weight: 600; color: {{ $c }};">SAFETY FEATURE</div>
                                <div style="font-size: 17px; font-weight: 700; line-height: 1.15;">{!! $txt($p['app']['feature'] ?? '', 'Our safety feature') !!}</div>
                                @if ($p['persona'])
                                    <div class="box" style="margin-top: 12px; padding: 8px 10px; border-radius: 9px;">
                                        <div style="font-size: 8.5px; font-weight: 600; color: #006D99;">BUILT FOR</div>
                                        <div style="font-size: 9.5px; line-height: 1.25;">{{ $p['persona']['who'] }}</div>
                                        <div style="margin-top: 4px; font-size: 8.5px; line-height: 1.25; color: #5B7480;">{{ $p['persona']['twist'] }}</div>
                                    </div>
                                @endif
                            </td>
                            @forelse ($p['screens'] as $n => $sc)
                                <td style="width: {{ $n ? 150 : 140 }}px; vertical-align: top; padding-left: {{ $n ? 10 : 0 }}px;">
                                    <div style="font-size: 8.5px; color: #5B7480; margin-bottom: 3px;">{{ $n + 1 }}. {{ $sc['title'] ?? 'Screen' }}</div>
                                    <div style="background: #002C3E; border-radius: 16px; padding: 4px;">
                                        <div style="background: #fff; border-radius: 13px; height: 226px; overflow: hidden;">
                                            <div style="background: {{ $c }}; color: #fff; font-size: 8.5px; font-weight: 700; padding: 5px 8px;">{{ ($p['app']['name'] ?? '') ?: 'Our app' }}</div>
                                            <div style="padding: 4px 7px;">
                                            @foreach ($sc['blocks'] ?? [] as $bl)
                                                @switch($bl['type'])
                                                    @case('heading')<div style="margin-top: 5px; font-size: 11px; font-weight: 700; line-height: 1.15;">{{ $bl['text'] ?? '' }}</div>@break
                                                    @case('text')<div style="margin-top: 5px; font-size: 8px; line-height: 1.3;">{{ $bl['text'] ?? '' }}</div>@break
                                                    @case('alert')<div style="margin-top: 5px; background: #FFF4D6; border-left: 3px solid #FBB61A; border-radius: 5px; padding: 4px 5px; font-size: 8px; line-height: 1.25; font-weight: 600;">{{ $bl['text'] ?? '' }}</div>@break
                                                    @case('message')<div style="margin-top: 5px; background: #F3F7F9; border-radius: 8px; padding: 4px 6px;"><div style="font-size: 7px; color: #5B7480;">{{ $bl['from'] ?? 'Someone' }}</div><div style="font-size: 8px; line-height: 1.25;">{{ $bl['text'] ?? '' }}</div></div>@break
                                                    @case('toggle')<table style="margin-top: 5px; width: 100%; border-collapse: collapse;"><tr><td style="font-size: 8px;">{{ $bl['text'] ?? '' }}</td><td style="width: 28px; text-align: right;"><span style="display: inline-block; font-size: 6.5px; font-weight: 700; padding: 2px 5px; border-radius: 7px; {{ ! empty($bl['on']) ? "background: $c; color: #fff;" : 'background: #DCE5E9; color: #5B7480;' }}">{{ ! empty($bl['on']) ? 'ON' : 'OFF' }}</span></td></tr></table>@break
                                                    @case('choice')<div style="margin-top: 5px; font-size: 8px; font-weight: 600;">{{ $bl['text'] ?? '' }}</div>@foreach ($bl['options'] ?? [] as $o)<div style="margin-top: 2px; border: 1px solid {{ $c }}; color: {{ $c }}; border-radius: 6px; padding: 2px 5px; font-size: 7.5px;">{{ $o }}</div>@endforeach @break
                                                    @case('checklist')@foreach ($bl['items'] ?? [] as $o)<div style="margin-top: 3px; font-size: 8px;"><span style="display: inline-block; width: 6px; height: 6px; border: 1px solid {{ $c }}; border-radius: 1px; margin-right: 3px;"></span>{{ $o }}</div>@endforeach @break
                                                    @case('picture')<div style="margin-top: 6px; text-align: center;">@if ($bl['img'])<img src="{{ $bl['img'] }}" style="width: 26px; height: 26px;" alt="">@endif<div style="font-size: 7.5px; line-height: 1.25;">{{ $bl['text'] ?? '' }}</div></div>@break
                                                    @case('timer')<div style="margin-top: 5px; text-align: center; font-size: 8px;">{{ $bl['text'] ?? 'Break' }}: <strong>{{ $bl['minutes'] ?? 5 }}:00</strong></div>@break
                                                    @case('button')<div style="margin-top: 5px; border-radius: 9px; padding: 4px; text-align: center; font-size: 8px; font-weight: 700; {{ ($bl['style'] ?? 'main') === 'plain' ? "border: 1px solid $c; color: $c;" : "background: $c; color: #fff;" }}">{{ $bl['text'] ?? 'Button' }}@if (! empty($bl['to'])) <span style="font-weight: 400;">→ {{ $bl['to'] }}</span>@endif</div>@break
                                                @endswitch
                                            @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            @empty
                                <td style="width: 440px; vertical-align: middle;">{!! $blank('Our screens') !!}</td>
                            @endforelse
                            @for ($k = count($p['screens']); $k > 0 && $k < 3; $k++)<td style="width: 150px;"></td>@endfor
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
