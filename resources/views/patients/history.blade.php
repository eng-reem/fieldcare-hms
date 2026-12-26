@extends('layouts.app')
@section('title', __('ui.medical_history'))
@section('content')
<div class="page-head"><div><h1>{{ __($item->exists ? 'ui.edit_history' : 'ui.add_history') }}</h1><x-patient-line :patient="$patient" /></div></div>
<form method="POST" action="{{ $item->exists ? route('patients.history.update', [$patient, $item]) : route('patients.history.store', $patient) }}">
    @csrf
    @if ($item->exists) @method('PUT') @endif
    <section class="panel"><div class="fields">
        <x-field name="history_type" :options="__('ui.history_types')" :value="$item->type" required />
        <x-field name="onset_date" type="date" :value="$item->onset_date?->toDateString()" :max="today()->toDateString()" />
        <x-field name="is_current" :options="['1' => __('ui.yes'), '0' => __('ui.no')]" :value="(int) $item->is_current" required />
        <x-field name="description" type="textarea" :value="$item->description" dir="auto" maxlength="2000" required wide />
        @if ($item->exists)<x-field name="reason" dir="auto" maxlength="500" :hint="__('ui.hints.reason')" wide />@endif
    </div></section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.save') }}</button><a class="btn btn-quiet" href="{{ route('patients.show', $patient) }}">{{ __('ui.cancel') }}</a></div>
</form>
@endsection
