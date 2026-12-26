@extends('layouts.app')
@section('title', __('ui.nav.patients'))
@section('content')
<div class="page-head">
    <div><h1>{{ __('ui.nav.patients') }}</h1><small class="text-secondary">{{ __('ui.patients_found', ['n' => number_format($patients->total())]) }}</small></div>
    <div class="d-flex gap-2 flex-wrap">@if (! $facilities && auth()->user()->canAny(['patients.manage', 'visits.manage']))<a class="btn btn-quiet" href="{{ route('patients.open') }}"><i class="bi bi-folder2-open" aria-hidden="true"></i> {{ __('ui.open_title') }}</a>@endif
    @can('patients.manage')<a class="btn btn-primary" href="{{ route('patients.create') }}"><i class="bi bi-person-plus" aria-hidden="true"></i> {{ __('ui.register_patient') }}</a>@endcan</div>
</div>
<form class="panel filters" method="GET" role="search">
    <div class="search"><label for="q">{{ __('ui.search') }}</label><input class="form-control" type="search" id="q" name="q" value="{{ $f['q'] }}" placeholder="{{ __('ui.patients_search') }}" autocomplete="off" dir="auto"></div>
    @if ($facilities)
        <div class="grow"><label for="facility">{{ __('ui.facility') }}</label><select class="form-select" id="facility" name="facility"><option value="">{{ __('ui.all_facilities') }}</option>@foreach ($facilities as $x)<option value="{{ $x->id }}" @selected($f['facility'] === (string) $x->id)>{{ $x->name }}</option>@endforeach</select></div>
    @endif
    @foreach (['gender' => 'genders', 'governorate' => 'governorates', 'status' => 'patient_statuses'] as $name => $list)
        <div><label for="{{ $name }}">{{ __("ui.fields.$name") }}</label><select class="form-select" id="{{ $name }}" name="{{ $name }}"><option value="">{{ __('ui.all') }}</option>@foreach (__("ui.$list") as $v => $label)<option value="{{ $v }}" @selected($f[$name] === $v)>{{ $label }}</option>@endforeach</select></div>
    @endforeach
    <div class="check"><input class="form-check-input" type="checkbox" id="incomplete" name="incomplete" value="1" @checked($f['incomplete'])> <label for="incomplete">{{ __('ui.incomplete_only') }}</label></div>
    <div class="actions"><button class="btn btn-primary">{{ __('ui.search') }}</button><a class="btn btn-quiet" href="{{ route('patients') }}">{{ __('ui.reset') }}</a>@if (auth()->user()->can('exports.identifiable'))<a class="btn btn-quiet" href="{{ route('patients.export', array_filter($f)) }}"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i> Excel</a>@endif</div>
</form>
<section class="panel">
    @if ($patients->isEmpty())
        <p class="empty">{{ __('ui.no_patients') }}@can('patients.manage')<br>{{ __('ui.no_patients_hint') }}@endcan</p>
    @else
        <div class="table-responsive"><table class="table table-hover">
            <thead><tr><th>{{ __('ui.fields.patient_no') }}</th><th>MRN</th><th>{{ __('ui.name') }}</th><th>{{ __('ui.fields.gender') }}</th><th>{{ __('ui.age') }}</th><th>{{ __('ui.fields.governorate') }}</th><th>{{ __('ui.fields.registration_date') }}</th><th>{{ __('ui.facility') }}</th><th>{{ __('ui.status') }}</th></tr></thead>
            <tbody>
            @foreach ($patients as $p)
                <tr>
                    <td><a href="{{ route('patients.show', $p) }}"><bdi class="code">{{ $p->patient_no }}</bdi></a></td>
                    <td>@if ($p->mrn)<bdi class="code">{{ $p->mrn }}</bdi>@else<span class="missing">{{ __('ui.unknown') }}</span>@endif</td>
                    <td><bdi>{{ $p->name }}</bdi></td>
                    <td>@if ($p->gender){{ __("ui.genders.$p->gender") }}@else<span class="missing">{{ __('ui.unknown') }}</span>@endif</td>
                    <td>@if ($p->age !== null){{ $p->age }}@else<span class="missing">{{ __('ui.unknown') }}</span>@endif</td>
                    <td>@if ($p->governorate){{ __("ui.governorates.$p->governorate") }}@else<span class="missing">{{ __('ui.unknown') }}</span>@endif</td>
                    <td class="text-nowrap">{{ $p->registration_date->format('Y-m-d') }}</td>
                    <td>{{ $p->facility->name }}</td>
                    <td class="text-nowrap"><span class="badge-status {{ $p->status }}">{{ __("ui.patient_statuses.$p->status") }}</span>@if ($p->missingFields()) <span class="badge-status open">{{ __('ui.incomplete') }}</span>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="pages">{{ $patients->links() }}</div>
    @endif
</section>
@endsection
