@extends('layouts.app')
@section('title', __('ui.nav.dashboard'))
@php
    $day = fn ($d) => $d?->locale(app()->getLocale())->translatedFormat('j M Y') ?? __('ui.unknown');
    $showNames = auth()->user()->can('patients.view');
    $icons = ['registered' => 'people', 'new_today' => 'person-plus', 'visits' => 'clipboard2-pulse', 'consultations' => 'chat-square-heart', 'served' => 'heart-pulse',
        'returning' => 'arrow-repeat', 'labs' => 'droplet-half', 'incomplete' => 'file-earmark-excel', 'verification' => 'patch-exclamation'];
    $wide = ['trend', 'diagnoses'];
@endphp
@section('content')
<div class="page-head">
    <h1>{{ __('ui.nav.dashboard') }}</h1>
    <div class="ranges">
        @foreach (['last_30' => 29, 'last_90' => 89, 'last_365' => 364, 'all_time' => null] as $label => $days)
            @php($range = ['from' => $days ? today()->subDays($days)->toDateString() : null, 'to' => $days ? today()->toDateString() : null])
            <a @class(['active' => $filters['from'] === $range['from'] && $filters['to'] === $range['to']]) href="{{ route('dashboard', array_map(fn ($v) => $v ?? '', $range + $filters)) }}">{{ __("ui.$label") }}</a>
        @endforeach
    </div>
</div>

<form class="panel filters" method="GET" aria-label="{{ __('ui.filters') }}">
    @foreach (['from', 'to'] as $name)
        <div><label for="{{ $name }}">{{ __("ui.$name") }}</label><input class="form-control" type="date" id="{{ $name }}" name="{{ $name }}" value="{{ $filters[$name] }}"></div>
    @endforeach
    @if ($orgWide)
        <div class="grow"><label for="facility">{{ __('ui.facility') }}</label><select class="form-select" id="facility" name="facility"><option value="">{{ __('ui.all_facilities') }}</option>
            @foreach ($facilities as $f)<option value="{{ $f->id }}" @selected($filters['facility'] === $f->id)>{{ $f->name }}</option>@endforeach</select></div>
    @endif
    @foreach (['department' => $departments, 'gender' => __('ui.genders'), 'age_group' => collect(config('fieldcare.age_groups'))->map(fn ($range, $label) => "\u{200E}$label\u{200E}")] as $name => $options)
        <div><label for="{{ $name }}">{{ __("ui.$name") }}</label><select class="form-select" id="{{ $name }}" name="{{ $name }}"><option value="">{{ __('ui.all') }}</option>
            @foreach ($options as $value => $label)<option value="{{ $value }}" @selected($filters[$name] === (string) $value)>{{ $label }}</option>@endforeach</select></div>
    @endforeach
    <div class="actions"><button class="btn btn-primary">{{ __('ui.apply') }}</button><a class="btn btn-quiet" href="{{ route('dashboard') }}">{{ __('ui.reset') }}</a></div>
    @if ($filters['department'])<p class="note"><i class="bi bi-info-circle" aria-hidden="true"></i> {{ __('ui.department_note') }}</p>@endif
</form>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

<div class="cards">
    @foreach ($icons as $key => $icon)
        <div @class(['panel stat', 'attention' => in_array($key, ['incomplete', 'verification']) && $cards[$key]])>
            <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
            <div>
                <span>{{ __("ui.cards.$key.0") }}</span>
                <strong data-card="{{ $key }}">{{ $cards[$key] === null ? '—' : number_format($cards[$key]) }}</strong>
                <small>{{ $cards[$key] === null ? __('ui.returning_needs_date') : __("ui.cards.$key.1", ['n' => $cards['labs_pending']]) }}</small>
            </div>
        </div>
    @endforeach
</div>

<div class="charts">
    @foreach ($charts as $key => $rows)
        <section @class(['panel', 'wide' => in_array($key, $wide)])>
            <h2>{{ __("ui.charts.$key") }}</h2>
            @if (array_sum(array_column($rows, 1)))
                <div class="chart" @style(['height:'.($key === 'trend' ? 240 : count($rows) * 40 + 16).'px'])><canvas role="img" aria-label="{{ __("ui.charts.$key") }}" data-chart="{{ $key === 'trend' ? 'columns' : 'bars' }}" data-label="{{ __('ui.count') }}" data-rows="{{ json_encode($rows, JSON_UNESCAPED_UNICODE) }}"></canvas></div>
                <details><summary>{{ __('ui.show_table') }}</summary><table class="table table-sm"><tbody>@foreach ($rows as [$label, $n])<tr><th scope="row">{{ $label }}</th><td>{{ number_format($n) }}</td></tr>@endforeach</tbody></table></details>
            @else
                <p class="empty">{{ __('ui.no_data') }}</p>
            @endif
        </section>
    @endforeach
</div>

<div class="recent">
    @foreach (['recent_patients' => $recentPatients, 'recent_visits' => $recentVisits] as $key => $rows)
        @php($isVisit = $key === 'recent_visits')
        <section class="panel">
            <h2>{{ __("ui.$key") }}</h2>
            @if ($rows->isEmpty())<p class="empty">{{ __('ui.no_data') }}</p>@else
            <div class="table-responsive"><table class="table">
                <thead><tr>@if ($isVisit)<th>{{ __('ui.visit_no') }}</th>@endif<th>{{ __('ui.patient_no') }}</th>@if ($showNames)<th>{{ __('ui.name') }}</th>@endif<th>{{ __('ui.date') }}</th><th>{{ $isVisit ? __('ui.status') : __('ui.facility') }}</th></tr></thead>
                <tbody>
                @foreach ($rows as $row)
                    @php($patient = $isVisit ? $row->patient : $row)
                    <tr>
                        @if ($isVisit)<td>@if ($showNames)<a href="{{ route('visits.show', $row) }}"><bdi class="code">{{ $row->visit_no }}</bdi></a>@else<bdi class="code">{{ $row->visit_no }}</bdi>@endif</td>@endif
                        <td>@if ($showNames)<a href="{{ route('patients.show', $patient) }}"><bdi class="code">{{ $patient->patient_no }}</bdi></a>@else<bdi class="code">{{ $patient->patient_no }}</bdi>@endif</td>
                        @if ($showNames)<td><bdi>{{ $patient->name ?? __('ui.unknown') }}</bdi></td>@endif
                        <td class="text-nowrap">{{ $day($isVisit ? $row->visit_date : $row->registration_date) }}</td>
                        <td>@if ($isVisit)<span class="badge-status {{ $row->status }}">{{ __("ui.visit_status.$row->status") }}</span>@else{{ $row->facility->name }}@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            @endif
        </section>
    @endforeach
</div>
@endsection
@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script src="{{ asset('dashboard.js') }}?v={{ filemtime(public_path('dashboard.js')) }}"></script>
@endpush
