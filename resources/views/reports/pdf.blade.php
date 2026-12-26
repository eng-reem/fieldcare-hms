{{-- Dates and codes keep their order inside Arabic text. --}}
@php($ltr = fn ($v) => $v !== null && ! preg_match('/\p{Arabic}/u', (string) $v) ? "\u{200E}$v\u{200E}" : $v)
<html lang="{{ app()->getLocale() }}"><head><style>
    body { font-size: 9.5pt; color: #17322f; } h1 { font-size: 16pt; color: #0a4f49; margin: 0; } h2 { font-size: 11pt; margin: 14pt 0 5pt; page-break-after: avoid; }
    table { border-collapse: collapse; width: 100%; } .data th, .data td { border-bottom: 0.2mm solid #dfe8e6; padding: 4pt 5pt; text-align: {{ app()->getLocale() === 'ar' ? 'right' : 'left' }}; }
    .data thead th { background: #e3f2ef; color: #0a4f49; } .data tbody th { font-weight: normal; } .facts th { width: 32%; color: #586f6c; } .danger td, .danger th { background: #fdecea; color: #8c1d18; font-weight: bold; }
    .note, .about { color: #586f6c; font-size: 8pt; }
</style></head><body>
<htmlpagefooter name="foot"><table class="note"><tr><td>{{ __('ui.demo_notice') }}</td><td style="text-align:{{ app()->getLocale() === 'ar' ? 'left' : 'right' }}">{PAGENO} / {nbpg}</td></tr></table></htmlpagefooter><sethtmlpagefooter name="foot" value="on" />
<table><tr><td style="width:16mm"><img src="{{ public_path('logo.svg') }}" width="42"></td><td><h1>{{ $title }}</h1><div class="about">{{ __('ui.org') }} · FieldCare HMS</div></td></tr></table>
<p class="about">@foreach ($about as [$k, $v]){{ $k }}: {{ $ltr($v) }}@if (! $loop->last) &nbsp;|&nbsp; @endif @endforeach</p>
@foreach ($tables as $t)
    <h2>{{ $t['title'] }}</h2>
    @if (! $t['rows'])<p>{{ $t['empty'] ?? __('ui.no_data') }}</p>@else
    <table class="data {{ empty($t['facts']) ? '' : 'facts' }} {{ empty($t['alert']) ? '' : 'danger' }}" @if (count($t['head']) > 8) style="font-size:7pt" @endif>@if ($t['head'])<thead><tr>@foreach ($t['head'] as $h)<th>{{ $h }}</th>@endforeach</tr></thead>@endif
        <tbody>@foreach ($t['rows'] as $row)<tr>@foreach ($row as $i => $cell)@if ($i === 0)<th>{{ $ltr($cell) }}</th>@else<td>{{ is_int($cell) || is_float($cell) ? rtrim(rtrim(number_format($cell, 2), '0'), '.') : ($cell === null || $cell === '' ? '—' : $ltr($cell)) }}</td>@endif @endforeach</tr>@endforeach</tbody></table>@endif
    @if ($t['note'])<p class="note">{{ __('ui.how_calculated') }} {{ $t['note'] }}</p>@endif
    @if (! empty($t['text']))<p class="note">{{ $t['text'] }}</p>@endif
@endforeach
@if (! empty($signatures))<table style="margin-top:16mm"><tr>@foreach ($signatures as $s)<td style="width:50%">{{ $s }}<br><br>................................................</td>@endforeach</tr></table>@endif
</body></html>
