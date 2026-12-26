@extends('layouts.app')
@php($new = ! $referral->exists)
@section('title', __($new ? 'ui.add_referral' : 'ui.edit_referral'))
@section('content')
<div class="page-head"><div><h1>{{ __($new ? 'ui.add_referral' : 'ui.edit_referral') }}</h1><x-patient-line :patient="$referral->patient"> · <bdi>{{ $referral->visit->visit_no }}</bdi></x-patient-line></div></div>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ __('ui.check_form') }}</div>@endif
<form method="POST" action="{{ $new ? route('referrals.store', $referral->visit) : route('referrals.update', $referral) }}">
    @csrf
    @unless ($new) @method('PUT') @endunless
    <section class="panel"><p class="text-secondary">{{ __('ui.referral_access_note') }}</p><div class="fields">
        <x-field name="referred_on" type="date" :value="$referral->referred_on?->toDateString()" :max="today()->toDateString()" required />
        <x-field name="to_facility_id" :options="$facilities" :value="$referral->to_facility_id" required />
        <x-field name="to_department_id" :options="$departments" :value="$referral->to_department_id" />
        <x-field name="follow_up_date" type="date" :value="$referral->follow_up_date?->toDateString()" />
        <x-field name="referral_reason" type="textarea" :value="$referral->reason" dir="auto" maxlength="2000" required wide />
        <x-field name="notes" type="textarea" :value="$referral->notes" dir="auto" maxlength="2000" wide />
        @unless ($new)<x-field name="reason" dir="auto" maxlength="500" :hint="__('ui.hints.reason')" wide />@endunless
    </div></section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.save') }}</button><a class="btn btn-quiet" href="{{ $new ? route('visits.show', $referral->visit) : route('referrals.show', $referral) }}">{{ __('ui.cancel') }}</a></div>
</form>
@endsection
