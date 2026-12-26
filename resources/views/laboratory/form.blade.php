@extends('layouts.app')
@php($new = ! $result->exists)
@section('title', __($new ? 'ui.add_lab' : 'ui.edit_lab'))
@section('content')
<div class="page-head"><div><h1>{{ $new ? __('ui.add_lab') : $result->test->name }}</h1><x-patient-line :patient="$visit->patient"> · <bdi>{{ $visit->visit_no }}</bdi></x-patient-line></div></div>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ __('ui.check_form') }}</div>@endif
<form method="POST" action="{{ $new ? route('laboratory.store', $visit) : route('laboratory.update', [$visit, $result]) }}">
    @csrf
    @unless ($new) @method('PUT') @endunless
    <section class="panel"><div class="fields">
        @if ($new)<x-field name="laboratory_test_id" :options="$tests" required />@endif
        <x-field name="lab_status" :options="__('ui.lab_status')" :value="$result->status" required data-confirm="cancelled" :data-confirm-text="__('ui.confirm_cancel_lab')" />
        <x-field name="collected_on" type="date" :value="$result->collected_on?->toDateString()" :max="today()->toDateString()" />
        <x-field name="result_on" type="date" :value="$result->result_on?->toDateString()" :max="today()->toDateString()" />
        <x-field name="result" :value="$result->result" dir="auto" maxlength="2000" :hint="__('ui.hints.result')" />
        <x-field name="unit" :value="$result->unit" dir="ltr" maxlength="30" :hint="$new ? __('ui.hints.unit') : null" />
        <x-field name="reference_range" :value="$result->reference_range" dir="ltr" maxlength="60" :hint="$new ? __('ui.hints.unit') : null" />
        <x-field name="facility_id" :label="__('ui.fields.lab_facility')" :options="$facilities" :value="$result->facility_id" />
        <x-field name="notes" type="textarea" :value="$result->notes" dir="auto" maxlength="2000" wide />
        @unless ($new)<x-field name="reason" dir="auto" maxlength="500" :hint="__('ui.hints.reason')" wide />@endunless
    </div></section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.save') }}</button><a class="btn btn-quiet" href="{{ route('visits.show', $visit) }}">{{ __('ui.cancel') }}</a></div>
</form>
@endsection
