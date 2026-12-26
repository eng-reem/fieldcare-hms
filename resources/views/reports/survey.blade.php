@extends('layouts.app')
@php($title = $survey->{'title_'.app()->getLocale()})
@section('title', $title)
@section('content')
<div class="page-head"><div><h1>{{ $title }}</h1><small class="text-secondary">{{ __('ui.survey_text') }}</small></div></div>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ __('ui.check_form') }}</div>@endif
<form method="POST" action="{{ route('reports.survey.store', $survey->id) }}">
    @csrf
    <section class="panel"><div class="fields">
        <x-field name="facility_id" :options="$facilities" :value="$facilities->count() === 1 ? $facilities->keys()[0] : null" required />
        <x-field name="responded_on" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required />
        <x-field name="gender" :options="__('ui.genders')" />
        <x-field name="age_group" :options="collect(config('fieldcare.age_groups'))->map(fn ($r, $label) => $label)" />
        @foreach ($questions as $q)<x-field name="answers[{{ $q['code'] }}]" :label="$q[app()->getLocale()]" :options="collect($q['options'])->pluck(app()->getLocale(), 'value')" required wide />@endforeach
    </div></section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.save') }}</button><a class="btn btn-quiet" href="{{ route('reports', 'meal') }}">{{ __('ui.cancel') }}</a></div>
</form>
@endsection
