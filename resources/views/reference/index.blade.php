@extends('layouts.app')
@php($dx = $list === 'diagnoses')
@section('title', $dx ? __('ui.nav.diagnoses') : __('ui.medications'))
@section('content')
<div class="page-head">
    <div class="ranges"><a href="{{ route('diagnoses') }}" @class(['active' => $dx])>{{ __('ui.nav.diagnoses') }}</a><a href="{{ route('medications') }}" @class(['active' => ! $dx])>{{ __('ui.medications') }}</a></div>
    @can('diagnoses.manage')<a class="btn btn-primary" href="{{ route("$list.create") }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __($dx ? 'ui.add_reference_diagnosis' : 'ui.add_medication') }}</a>@endcan
</div>
<x-filters :f="$f" :reset="route($list)" :fields="array_filter(['q' => ['search', __('ui.reference_search')], 'category' => $dx ? ['select', __('ui.diagnosis_categories')] : null, 'active' => ['select', ['1' => __('ui.active'), '0' => __('ui.inactive_state')]]])" />
<section class="panel">
    @if ($dx)<p class="text-secondary">{{ __('ui.icd_sample') }}</p>@endif
    @if ($rows->isEmpty())<p class="empty">{{ __('ui.no_data') }}</p>@else
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr>@foreach ($dx ? ['icd_code', 'name_en_only', 'name_ar_only', 'category', 'used_in', 'state'] : ['code', 'name_en_only', 'name_ar_only', 'form', 'strength', 'state'] as $h)<th>{{ __("ui.fields.$h") }}</th>@endforeach<th><span class="visually-hidden">{{ __('ui.actions') }}</span></th></tr></thead>
        <tbody>
        @foreach ($rows as $row)
            <tr>
                <td><b><bdi>{{ ($dx ? $row->icd10?->code : $row->code) ?? '—' }}</bdi></b></td><td dir="ltr" class="text-start"><bdi>{{ $row->name_en }}</bdi></td><td><bdi>{{ $row->name_ar ?? '—' }}</bdi></td>
                @if ($dx)<td>{{ __("ui.diagnosis_categories.$row->category") }}</td><td>{{ $row->visit_diagnoses_count }}</td>@else<td><bdi>{{ $row->form ?? '—' }}</bdi></td><td><bdi>{{ $row->strength ?? '—' }}</bdi></td>@endif
                <td><span class="badge-status {{ $row->is_active ? '' : 'inactive' }}">{{ __($row->is_active ? 'ui.active' : 'ui.inactive_state') }}</span></td>
                <td>@can('diagnoses.manage')<a href="{{ route("$list.edit", $row) }}" aria-label="{{ __('ui.edit') }}: {{ $row->name }}">{{ __('ui.edit') }}</a>@endcan</td>
            </tr>
        @endforeach
        </tbody>
    </table></div><div class="pages">{{ $rows->links() }}</div>
    @endif
</section>
@endsection
