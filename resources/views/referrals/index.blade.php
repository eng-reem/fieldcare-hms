@extends('layouts.app')
@php($refs = $list === 'referrals')
@section('title', __('ui.nav.referrals'))
@section('content')
<div class="page-head"><div class="ranges"><a href="{{ route('referrals') }}" @class(['active' => $refs])>{{ __('ui.referrals') }}</a><a href="{{ route('referrals.follow-ups') }}" @class(['active' => ! $refs])>{{ __('ui.follow_ups') }}</a></div>
    <small class="text-secondary">{{ __('ui.records_found', ['n' => number_format($rows->total())]) }}</small></div>
<x-filters :f="$f" :reset="route($refs ? 'referrals' : 'referrals.follow-ups')" :fields="array_filter(['q' => ['search', __('ui.patients_search')], 'from' => ['date'], 'to' => ['date'],
    'direction' => $refs && ! $facilities ? ['select', __('ui.directions')] : null, 'facility' => $facilities ? ['select', $facilities] : null, 'status' => ['select', __($refs ? 'ui.referral_status' : 'ui.follow_up_status')]])" />
<section class="panel">
    @if ($rows->isEmpty())<p class="empty">{{ __('ui.no_data') }}</p>
    @elseif ($refs) @include('referrals.table', ['referrals' => $rows, 'full' => true])
    @else @include('referrals.follow-table', ['followUps' => $rows, 'full' => true]) @endif
    <div class="pages">{{ $rows->links() }}</div>
</section>
@endsection
