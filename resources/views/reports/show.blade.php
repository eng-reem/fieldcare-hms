@extends('layouts.app')
@section('title', $title)
@php($query = array_filter($filters + ['group' => $group]) + ['from' => '', 'to' => ''])
@section('content')
<div class="page-head no-print"><h1>{{ __('ui.nav.reports') }}</h1><div class="ranges">
    @foreach (\App\Services\ReportStats::TYPES as $type)<a href="{{ route('reports', ['report' => $type] + $query) }}" @class(['active' => $type === $report])>{{ __("ui.report_types.$type") }}</a>@endforeach</div></div>
<div class="print-only report-head"><img src="{{ asset('logo.svg') }}" width="44" height="44" alt=""><div><h1>{{ $title }}</h1><span>{{ __('ui.org') }} · FieldCare HMS</span></div>
    <dl>@foreach ($about as [$k, $v])<div><dt>{{ $k }}</dt><dd><bdi>{{ $v }}</bdi></dd></div>@endforeach</dl></div>
<x-filters :f="$filters + ['group' => $group]" :reset="route('reports', $report)" :fields="array_filter(['from' => ['date'], 'to' => ['date'], 'facility' => $facilities ? ['select', $facilities] : null, 'department' => ['select', $departments], 'group' => $report === 'activity' ? ['select', __('ui.groups')] : null])">
    <a class="btn btn-quiet" href="{{ route('reports.excel', ['report' => $report] + $query) }}"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i> Excel</a>
    <a class="btn btn-quiet" href="{{ route('reports.pdf', ['report' => $report] + $query) }}"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> PDF</a>
    <button type="button" class="btn btn-quiet" data-print><i class="bi bi-printer" aria-hidden="true"></i> {{ __('ui.print') }}</button>
</x-filters>
@if ($errorText)<div class="alert alert-danger" role="alert">{{ $errorText }}</div>@endif
@if ($filters['department'])<p class="text-secondary"><i class="bi bi-info-circle" aria-hidden="true"></i> {{ __('ui.department_note') }}</p>@endif
@if ($surveys->isNotEmpty())<section class="panel no-print mb-3"><h2>{{ __('ui.add_response') }}</h2>@foreach ($surveys as $s)<a class="btn btn-quiet" href="{{ route('reports.survey', $s->id) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ $s->{'title_'.app()->getLocale()} }}</a>@endforeach</section>@endif
<div class="report">
@foreach ($tables as $t)
    @php($simple = count($t['head']) === 2 && ! $t['chart'])
    <section @class(['panel', 'wide' => $simple || count($t['head']) > 4 || $t['chart'] === 'columns'])>
        <h2>{{ $t['title'] }}</h2>
        @if (! $t['rows'])<p class="empty">{{ __('ui.no_data') }}</p>
        @elseif ($simple)
            <dl class="figures">@foreach ($t['rows'] as [$label, $value])<div><dt>{{ $label }}</dt><dd>{{ is_int($value) ? number_format($value) : ($value ?? '—') }}</dd></div>@endforeach</dl>
        @else
            @if ($t['chart'] && array_sum(array_column($t['rows'], 1)))<div class="chart" style="height:{{ $t['chart'] === 'columns' ? 240 : count($t['rows']) * 40 + 16 }}px"><canvas role="img" aria-label="{{ $t['title'] }}" data-chart="{{ $t['chart'] }}" data-label="{{ $t['head'][1] }}" data-rows="{{ json_encode(array_map(fn ($r) => [$r[0], $r[1]], $t['rows']), JSON_UNESCAPED_UNICODE) }}"></canvas></div>@endif
            <div @class(['table-responsive', 'tall' => count($t['rows']) > 14])><table class="table table-sm"><thead><tr>@foreach ($t['head'] as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($t['rows'] as $row)<tr>@foreach ($row as $i => $cell)@if ($i === 0)<th scope="row"><bdi>{{ $cell }}</bdi></th>@else<td>{{ is_int($cell) || is_float($cell) ? rtrim(rtrim(number_format($cell, 2), '0'), '.') : ($cell ?? '—') }}</td>@endif @endforeach</tr>@endforeach</tbody></table></div>
        @endif
        @if ($t['note'])<p class="how"><b>{{ __('ui.how_calculated') }}</b> {{ $t['note'] }}</p>@endif
    </section>
@endforeach
</div>
@endsection
@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script src="{{ asset('dashboard.js') }}?v={{ filemtime(public_path('dashboard.js')) }}"></script>
@endpush
