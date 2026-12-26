@extends('layouts.app')
@php($new = ! $patient->exists)
@section('title', $new ? __('ui.register_patient') : __('ui.edit_patient'))
@section('content')
<div class="page-head"><div><h1>{{ $new ? __('ui.register_patient') : __('ui.edit_patient') }}</h1><small class="text-secondary">@if ($new){{ __('ui.hints.auto_ids') }}@else<bdi>{{ $patient->patient_no }}</bdi> · <bdi>{{ $patient->name }}</bdi>@endif</small></div></div>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ __('ui.check_form') }}</div>@endif
<form method="POST" action="{{ $new ? route('patients.store') : route('patients.update', $patient) }}" autocomplete="off">
    @csrf
    @unless ($new) @method('PUT') @endunless
    @if (session('similar'))
        <section class="panel similar" role="alert">
            <h2><i class="bi bi-people" aria-hidden="true"></i> {{ __('ui.similar_title') }}</h2>
            <p>{{ __('ui.similar_text') }}</p>
            <ul>@foreach (session('similar') as $s)
                <li>@if ($s['url'])<a href="{{ $s['url'] }}" target="_blank" rel="noopener"><bdi>{{ $s['no'] }}</bdi></a> · <bdi>{{ $s['name'] }}</bdi> · <bdi>{{ $s['born'] ?? __('ui.unknown') }}</bdi>@else<bdi>{{ $s['no'] }}</bdi> · {{ __('ui.similar_other') }} (<a href="{{ route('patients.open', ['patient_no' => $s['no']]) }}" target="_blank" rel="noopener">{{ __('ui.open_record') }}</a>)@endif · {{ $s['facility'] }}</li>
            @endforeach</ul>
            <input class="form-check-input" type="checkbox" id="confirmed" name="confirmed" value="1"> <label for="confirmed">{{ __('ui.similar_confirm') }}</label>
        </section>
    @endif
    <section class="panel">
        <h2>{{ __('ui.sections.identification') }}</h2>
        <div class="fields">
            <x-field name="name_ar" :value="$patient->name_ar" dir="rtl" lang="ar" maxlength="150" :hint="__('ui.hints.name')" />
            <x-field name="name_en" :value="$patient->name_en" dir="ltr" lang="en" maxlength="150" />
            <x-field name="national_id" :value="$patient->national_id" dir="ltr" inputmode="numeric" maxlength="9" />
            @if (! $new && ! $patient->mrn)<x-field name="mrn" dir="ltr" placeholder="MRN-000000" :hint="__('ui.hints.mrn')" />@endif
            <x-field name="date_of_birth" type="date" :value="$patient->date_of_birth?->toDateString()" :max="today()->toDateString()"><small id="age-now" data-label="{{ __('ui.age') }}" data-unit="{{ __('ui.years_short') }}" data-empty="{{ __('ui.hints.dob') }}" aria-live="polite"></small></x-field>
            <x-field name="reported_age" type="number" min="0" max="120" :value="$patient->reported_age" />
            <x-field name="gender" :options="__('ui.genders')" :value="$patient->gender" :required="$new || $patient->gender" />
            <x-field name="nationality" :options="__('ui.nationalities')" :value="$patient->nationality" />
        </div>
    </section>
    <section class="panel">
        <h2>{{ __('ui.sections.demographics') }}</h2>
        <div class="fields">
            <x-field name="governorate" :options="__('ui.governorates')" :value="$patient->governorate" :required="$new || $patient->governorate" />
            <x-field name="city" :value="$patient->city" dir="auto" maxlength="100" />
            <x-field name="area" :value="$patient->area" dir="auto" maxlength="100" />
            <x-field name="address" :value="$patient->address" dir="auto" maxlength="255" />
            <x-field name="phone" type="tel" :value="$patient->phone" dir="ltr" maxlength="20" />
            <x-field name="marital_status" :options="__('ui.marital_statuses')" :value="$patient->marital_status" />
            <x-field name="household_size" type="number" min="1" max="60" :value="$patient->household_size" />
            <x-field name="children_count" type="number" min="0" max="59" :value="$patient->children_count" />
        </div>
    </section>
    <section class="panel">
        <h2>{{ __('ui.sections.additional') }}</h2>
        <div class="fields">
            <x-field name="registration_date" type="date" :value="$patient->registration_date?->toDateString()" :max="today()->toDateString()" required />
            @if ($facilities)<x-field name="facility_id" :options="$facilities->pluck('name', 'id')" :value="$patient->facility_id" required />@endif
            @unless ($new)<x-field name="status" :options="__('ui.patient_statuses')" :value="$patient->status" required data-confirm="deceased" :data-confirm-text="__('ui.confirm_deceased')" />@endunless
            <x-field name="notes" type="textarea" :value="$patient->notes" dir="auto" maxlength="2000" wide />
            @unless ($new)<x-field name="reason" dir="auto" maxlength="500" :hint="__('ui.hints.reason')" wide />@endunless
        </div>
    </section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.save') }}</button><a class="btn btn-quiet" href="{{ $new ? route('patients') : route('patients.show', $patient) }}">{{ __('ui.cancel') }}</a><small>{{ __('ui.required_note') }}</small></div>
</form>
@endsection
