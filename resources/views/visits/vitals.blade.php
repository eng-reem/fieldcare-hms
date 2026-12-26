@extends('layouts.app')
@php($new = ! $vital->exists)
@section('title', __($new ? 'ui.add_vitals' : 'ui.edit_vitals'))
@section('content')
<div class="page-head"><div><h1>{{ __($new ? 'ui.add_vitals' : 'ui.edit_vitals') }}</h1><x-patient-line :patient="$visit->patient"> · <bdi>{{ $visit->visit_no }}</bdi></x-patient-line></div></div>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ __('ui.check_form') }}</div>@endif
<form method="POST" action="{{ $new ? route('visits.vitals.store', $visit) : route('visits.vitals.update', [$visit, $vital]) }}">
    @csrf
    @unless ($new) @method('PUT') @endunless
    <section class="panel"><p class="text-secondary">{{ __('ui.vitals_text') }}</p><div class="fields">
        <x-field name="measured_at" type="datetime-local" :value="$vital->measured_at->format('Y-m-d\TH:i')" :max="now()->format('Y-m-d\TH:i')" required />
        @foreach (\App\Models\VitalSign::LIMITS as $name => [$min, $max])
            <x-field :name="$name" type="number" :value="$vital->$name" :label="__('ui.fields.'.$name).' ('.__('ui.vital_units.'.$name).')'" :min="$min" :max="$max" :step="in_array($name, \App\Models\VitalSign::DECIMALS, true) ? '0.1' : '1'" inputmode="decimal" dir="ltr" />
        @endforeach
        <x-field name="notes" :value="$vital->notes" dir="auto" maxlength="500" wide />
        @unless ($new)<x-field name="reason" dir="auto" maxlength="500" :hint="__('ui.hints.reason')" wide />@endunless
    </div></section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.save') }}</button><a class="btn btn-quiet" href="{{ route('visits.show', $visit) }}">{{ __('ui.cancel') }}</a></div>
</form>
@endsection
