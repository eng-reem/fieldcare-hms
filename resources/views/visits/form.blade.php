@extends('layouts.app')
@php
    $new = ! $visit->exists;
    $rows = old('diagnoses', $new ? [] : $visit->diagnoses->map->only('diagnosis_id', 'documented_text')->all()) ?: [[]];
@endphp
@section('title', $new ? __('ui.add_visit') : __('ui.edit_visit'))
@section('content')
<div class="page-head"><div><h1>{{ $new ? __('ui.add_visit') : __('ui.edit_visit') }}@unless ($new) <bdi>{{ $visit->visit_no }}</bdi>@endunless</h1><x-patient-line :patient="$visit->patient" /></div></div>
<x-allergies :patient="$visit->patient" />
@if ($visit->patient->status === 'deceased')<div class="alert alert-warning">{{ __('ui.deceased_notice') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ __('ui.check_form') }}</div>@endif
<form method="POST" action="{{ $new ? route('visits.store', $visit->patient) : route('visits.update', $visit) }}">
    @csrf
    @unless ($new) @method('PUT') @endunless
    <section class="panel"><h2>{{ __('ui.sections.visit') }}</h2><div class="fields">
        <x-field name="visit_date" type="date" :value="$visit->visit_date?->toDateString()" :max="today()->toDateString()" required />
        <x-field name="visit_time" type="time" :value="substr((string) $visit->visit_time, 0, 5)" required />
        <x-field name="department_id" :options="$departments->count() > 1 ? $departments->map(fn ($d) => $d->pluck('name', 'id')) : ($departments->first()?->pluck('name', 'id') ?? [])" :value="$visit->department_id" required />
        <x-field name="visit_type" :options="__('ui.visit_types')" :value="$visit->visit_type" required />
        <x-field name="triage" :options="__('ui.triage')" :value="$visit->triage" :hint="__('ui.hints.triage')" />
        <x-field name="provider_id" :options="$clinicians" :value="$visit->provider_id" />
        <x-field name="provider_name" :value="$visit->provider_id ? null : $visit->provider_name" dir="auto" maxlength="100" :hint="__('ui.hints.clinician')" />
        <x-field name="visit_status" :options="__('ui.visit_status')" :value="$visit->status" required data-confirm="cancelled" :data-confirm-text="__('ui.confirm_cancel_visit')" />
    </div></section>
    <section class="panel"><h2>{{ __('ui.sections.clinical') }}</h2><p class="text-secondary">{{ __('ui.as_documented') }}</p><div class="fields">
        <x-field name="chief_complaint" type="textarea" :value="$visit->chief_complaint" dir="auto" maxlength="2000" wide rows="2" />
        <x-field name="symptoms" type="textarea" :value="$visit->symptoms" dir="auto" maxlength="4000" wide />
        <x-field name="clinical_notes" type="textarea" :value="$visit->clinical_notes" dir="auto" maxlength="10000" wide />
        <x-field name="treatment_outcome" :options="__('ui.outcomes')" :value="$visit->treatment_outcome" />
        <x-field name="follow_up_date" type="date" :value="$visit->follow_up_date?->toDateString()" />
    </div></section>
    <section class="panel" data-rows><h2>{{ __('ui.fields.diagnoses') }}</h2><p class="text-secondary">{{ __('ui.hints.diagnoses') }}</p>
        <div data-list>@foreach ($rows as $i => $row) @include('visits.diagnosis-row') @endforeach</div>
        <template>@include('visits.diagnosis-row', ['i' => '__i__', 'row' => []])</template>
        <button type="button" class="btn btn-quiet" data-add><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('ui.add_diagnosis') }}</button>
    </section>
    @unless ($new)<section class="panel"><x-field name="reason" dir="auto" maxlength="500" :hint="__('ui.hints.reason')" /></section>@endunless
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.save') }}</button><a class="btn btn-quiet" href="{{ $new ? route('patients.show', $visit->patient) : route('visits.show', $visit) }}">{{ __('ui.cancel') }}</a><small>{{ __('ui.required_note') }}</small></div>
</form>
@endsection
