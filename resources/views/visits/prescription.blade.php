@extends('layouts.app')
@php
    $new = ! $prescription->exists;
    $rows = old('items', $new ? [] : $prescription->items->map->only('medication_id', 'dosage', 'frequency', 'route', 'duration', 'quantity', 'notes')->all()) ?: [[]];
@endphp
@section('title', __($new ? 'ui.add_prescription' : 'ui.edit_prescription'))
@section('content')
<div class="page-head"><div><h1>{{ __($new ? 'ui.add_prescription' : 'ui.edit_prescription') }}</h1><x-patient-line :patient="$visit->patient"> · <bdi>{{ $visit->visit_no }}</bdi></x-patient-line></div></div>
<x-allergies :patient="$visit->patient" remind />
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first('items') ?: __('ui.check_form') }}</div>@endif
<form method="POST" action="{{ $new ? route('visits.prescriptions.store', $visit) : route('visits.prescriptions.update', [$visit, $prescription]) }}">
    @csrf
    @unless ($new) @method('PUT') @endunless
    <section class="panel"><p class="text-secondary">{{ __('ui.as_documented') }}</p><div class="fields">
        <x-field name="prescribed_on" type="date" :value="$prescription->prescribed_on?->toDateString()" :max="today()->toDateString()" required />
        <x-field name="clinician_id" :options="$clinicians" :value="$prescription->clinician_id" />
        <x-field name="clinician_name" :value="$prescription->clinician_id ? null : $prescription->clinician_name" dir="auto" maxlength="100" :hint="__('ui.hints.clinician')" />
    </div></section>
    <section class="panel" data-rows><h2>{{ __('ui.fields.items') }}</h2>
        <div data-list>@foreach ($rows as $i => $row) @include('visits.item-row') @endforeach</div>
        <template>@include('visits.item-row', ['i' => '__i__', 'row' => []])</template>
        <button type="button" class="btn btn-quiet" data-add><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('ui.add_medication_row') }}</button>
    </section>
    <section class="panel"><div class="fields"><x-field name="notes" type="textarea" :value="$prescription->notes" dir="auto" maxlength="2000" wide />@unless ($new)<x-field name="reason" dir="auto" maxlength="500" :hint="__('ui.hints.reason')" wide />@endunless</div></section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.save') }}</button><a class="btn btn-quiet" href="{{ route('visits.show', $visit) }}">{{ __('ui.cancel') }}</a></div>
</form>
@endsection
