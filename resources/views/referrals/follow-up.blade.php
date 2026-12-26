@extends('layouts.app')
@section('title', __('ui.follow_ups'))
@section('content')
<div class="page-head"><div><h1>{{ __('ui.follow_up_on', ['date' => $item->due_on->format('Y-m-d')]) }}</h1><x-patient-line :patient="$item->patient"> · <bdi>{{ $item->visit->visit_no }}</bdi> · {{ $item->visit->facility->name }}</x-patient-line></div></div>
<form method="POST" action="{{ route('referrals.follow-ups.update', $item) }}">
    @csrf @method('PUT')
    <section class="panel"><p class="text-secondary">{{ __('ui.follow_up_date_note') }}</p><div class="fields">
        <x-field name="follow_up_status" :options="Arr::except(__('ui.follow_up_status'), 'overdue')" :value="$item->status" required />
        <x-field name="completed_visit_id" :options="$visits" :value="$item->completed_visit_id" :hint="$visits->isEmpty() ? __('ui.no_later_visit') : null" />
        <x-field name="notes" type="textarea" :value="$item->notes" dir="auto" maxlength="2000" wide />
    </div></section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.save') }}</button><a class="btn btn-quiet" href="{{ route('referrals.follow-ups') }}">{{ __('ui.cancel') }}</a></div>
</form>
@endsection
