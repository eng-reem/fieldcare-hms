@extends('layouts.app')
@section('title', __('ui.open_title'))
@section('content')
<div class="page-head"><div><h1>{{ __('ui.open_title') }}</h1><small class="text-secondary">{{ __('ui.open_text') }}</small></div></div>
<form method="POST" action="{{ route('patients.open.store') }}" autocomplete="off">
    @csrf
    <section class="panel">
        <div class="fields">
            <x-field name="patient_no" :value="$patientNo" dir="ltr" placeholder="FC-000000" required />
            <x-field name="national_id" dir="ltr" inputmode="numeric" maxlength="9" />
            <x-field name="date_of_birth" type="date" />
        </div>
    </section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.open_record') }}</button><a class="btn btn-quiet" href="{{ route('patients') }}">{{ __('ui.cancel') }}</a></div>
</form>
@endsection
