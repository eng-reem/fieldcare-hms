@extends('layouts.app')
@section('title', __('ui.nav.settings'))
@php($state = fn ($row) => '<span class="badge-status '.($row->is_active ? '' : 'inactive').'">'.e(__($row->is_active ? 'ui.active' : 'ui.inactive_state')).'</span>')
@section('content')
<div class="page-head"><h1>{{ __('ui.nav.settings') }}</h1></div>
<div @class(['alert', 'alert-info' => $backup && $backup['fresh'], 'alert-warning' => ! $backup || ! $backup['fresh']])><i class="bi bi-hdd" aria-hidden="true"></i> @if ($backup){{ __('ui.last_backup') }} <bdi>{{ $backup['at']->format('Y-m-d H:i') }}</bdi> (<bdi dir="ltr">{{ $backup['size'] }}</bdi>) @else{{ __('ui.no_backup') }}@endif</div>
<section class="panel mb-3"><div class="section-head"><h2>{{ __('ui.facilities_departments') }}</h2><a class="btn btn-quiet" href="{{ route('settings.facilities.create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('ui.add_facility') }}</a></div>
    @foreach ($facilities as $f)
        <div class="entry"><div class="section-head"><span><b>{{ $f->name }}</b> · <bdi class="code">{{ $f->code }}</bdi> · {{ __("ui.facility_types.$f->type") }} · {{ __("ui.governorates.$f->governorate") }} {!! $state($f) !!}</span>
            <span class="d-flex"><a class="btn btn-quiet" href="{{ route('settings.facilities.edit', $f) }}" aria-label="{{ __('ui.edit') }}: {{ $f->name }}">{{ __('ui.edit') }}</a><a class="btn btn-quiet" href="{{ route('settings.departments.create', $f) }}">{{ __('ui.add_department') }}</a></span></div>
            @foreach ($f->departments as $d)<a @class(['btn', 'btn-quiet', 'text-decoration-line-through' => ! $d->is_active]) href="{{ route('settings.departments.edit', [$f, $d]) }}">{{ $d->name }}@unless ($d->is_active) ({{ __('ui.inactive_state') }})@endunless</a>@endforeach</div>
    @endforeach
</section>
<section class="panel"><div class="section-head"><h2>{{ __('ui.laboratory_tests') }}</h2><a class="btn btn-quiet" href="{{ route('settings.tests.create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('ui.add_test') }}</a></div>
    <div class="table-responsive"><table class="table table-hover"><thead><tr>@foreach (['code', 'name', 'category', 'result_type', 'unit', 'reference_range', 'is_sensitive', 'state'] as $h)<th>{{ __("ui.fields.$h") }}</th>@endforeach<th><span class="visually-hidden">{{ __('ui.actions') }}</span></th></tr></thead>
        <tbody>@foreach ($tests as $t)<tr><td><b><bdi>{{ $t->code }}</bdi></b></td><td>{{ $t->name }}</td><td>{{ __("ui.lab_categories.$t->category") }}</td><td>{{ __("ui.result_types.$t->result_type") }}</td><td><bdi>{{ $t->unit ?? '—' }}</bdi></td><td><bdi>{{ $t->reference_range ?? '—' }}</bdi></td><td>{{ __($t->is_sensitive ? 'ui.yes' : 'ui.no') }}</td><td>{!! $state($t) !!}</td><td><a href="{{ route('settings.tests.edit', $t) }}" aria-label="{{ __('ui.edit') }}: {{ $t->name }}">{{ __('ui.edit') }}</a></td></tr>@endforeach</tbody></table></div>
</section>
@endsection
