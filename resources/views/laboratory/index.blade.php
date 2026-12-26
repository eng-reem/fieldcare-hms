@extends('layouts.app')
@section('title', __('ui.nav.laboratory'))
@section('content')
<div class="page-head"><div><h1>{{ __('ui.nav.laboratory') }}</h1><small class="text-secondary">{{ __('ui.results_found', ['n' => number_format($results->total())]) }}</small></div></div>
<x-filters :f="$f" :reset="route('laboratory')" :fields="array_filter(['q' => ['search', __('ui.visits_search')], 'from' => ['date'], 'to' => ['date'], 'facility' => $facilities ? ['select', $facilities->pluck('name', 'id')] : null, 'test' => ['select', $tests], 'status' => ['select', __('ui.lab_status')]])">@if (auth()->user()->can('exports.identifiable'))<a class="btn btn-quiet" href="{{ route('laboratory.export', array_filter($f)) }}"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i> Excel</a>@endif</x-filters>
<section class="panel">@include('laboratory.table', ['full' => true])<div class="pages">{{ $results->links() }}</div></section>
@endsection
