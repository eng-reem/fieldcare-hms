@extends('layouts.app')
@section('title', __('ui.nav.visits'))
@section('content')
<div class="page-head"><div><h1>{{ __('ui.nav.visits') }}</h1><small class="text-secondary">{{ __('ui.visits_found', ['n' => number_format($visits->total())]) }}</small></div>
    @can('visits.manage')<small class="text-secondary">{{ __('ui.visit_start_hint') }}</small>@endcan</div>
<x-filters :f="$f" :reset="route('visits')" :fields="array_filter(['q' => ['search', __('ui.visits_search')], 'from' => ['date'], 'to' => ['date'], 'facility' => $facilities ? ['select', $facilities->pluck('name', 'id')] : null,
    'department' => ['select', $departments], 'visit_type' => ['select', __('ui.visit_types')], 'triage' => ['select', __('ui.triage')], 'status' => ['select', __('ui.visit_status')]])">@if (auth()->user()->can('exports.identifiable'))<a class="btn btn-quiet" href="{{ route('visits.export', array_filter($f)) }}"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i> Excel</a>@endif</x-filters>
<section class="panel">
    @if ($visits->isEmpty())<p class="empty">{{ __('ui.no_data') }}</p>@else
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>{{ __('ui.visit_no') }}</th><th>{{ __('ui.fields.patient_no') }}</th><th>{{ __('ui.name') }}</th><th>{{ __('ui.date') }}</th><th>{{ __('ui.department') }}</th>@if ($facilities)<th>{{ __('ui.facility') }}</th>@endif<th>{{ __('ui.fields.visit_type') }}</th><th>{{ __('ui.fields.diagnoses') }}</th><th>{{ __('ui.status') }}</th></tr></thead>
        <tbody>
        @foreach ($visits as $v)
            <tr>
                <td><a href="{{ route('visits.show', $v) }}"><bdi class="code">{{ $v->visit_no }}</bdi></a></td>
                <td><a href="{{ route('patients.show', $v->patient) }}"><bdi class="code">{{ $v->patient->patient_no }}</bdi></a></td>
                <td><bdi>{{ $v->patient->name }}</bdi></td>
                <td class="text-nowrap">@if ($v->visit_date){{ $v->visit_date->format('Y-m-d') }}@else<span class="missing">{{ __('ui.unknown') }}</span>@endif</td>
                <td>{{ $v->department->name }}</td>@if ($facilities)<td>{{ $v->facility->name }}</td>@endif
                <td>{{ __("ui.visit_types.$v->visit_type") }}@if ($v->triage) <span class="badge-status triage-{{ $v->triage }}">{{ __("ui.triage.$v->triage") }}</span>@endif</td>
                <td>@forelse ($v->diagnoses as $d)<div>{{ $d->label }}</div>@empty<span class="missing {{ $v->status === 'completed' ? '' : 'optional' }}">{{ __('ui.unknown') }}</span>@endforelse</td>
                <td><span class="badge-status {{ $v->status }}">{{ __("ui.visit_status.$v->status") }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    <div class="pages">{{ $visits->links() }}</div>
    @endif
</section>
@endsection
