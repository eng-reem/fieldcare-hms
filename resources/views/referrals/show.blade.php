@extends('layouts.app')
@section('title', $referral->referral_no)
@section('content')
<div class="panel patient-head">
    <span class="avatar" aria-hidden="true"><i class="bi bi-arrow-left-right"></i></span>
    <div><h1><bdi>{{ $referral->referral_no }}</bdi></h1><x-patient-line :patient="$referral->patient" /></div>
    <span class="badge-status {{ $referral->status }}">{{ __("ui.referral_status.$referral->status") }}</span>
    <a class="btn btn-quiet" href="{{ route('referrals.letter', $referral) }}"><i class="bi bi-printer" aria-hidden="true"></i> {{ __('ui.letter') }}</a>
    @if ($referral->editableBy(auth()->user()))<a class="btn btn-primary" href="{{ route('referrals.edit', $referral) }}"><i class="bi bi-pencil" aria-hidden="true"></i> {{ __('ui.edit') }}</a>@endif
</div>
<section class="panel"><dl class="details">
    @foreach (['referred_on' => $referral->referred_on->format('Y-m-d'), 'visit_id' => $referral->visit->visit_no, 'from_facility_id' => $referral->fromFacility->name, 'from_department_id' => $referral->fromDepartment?->name, 'to_facility_id' => $referral->toFacility->name, 'to_department_id' => $referral->toDepartment?->name, 'follow_up_date' => $referral->follow_up_date?->format('Y-m-d')] as $field => $value)
        <div><dt>{{ __("ui.fields.$field") }}</dt><dd>@if ($field === 'visit_id')<a href="{{ route('visits.show', $referral->visit) }}"><bdi>{{ $value }}</bdi></a>@elseif ($value)<bdi>{{ $value }}</bdi>@else<span class="missing optional">{{ __('ui.unknown') }}</span>@endif</dd></div>
    @endforeach
    </dl>
    @foreach (['referral_reason' => $referral->reason, 'outcome' => $referral->outcome, 'notes' => $referral->notes] as $field => $value)<h3>{{ __("ui.fields.$field") }}</h3><p class="note-text" dir="auto">@if ($value){{ $value }}@else<span class="missing optional">{{ __('ui.unknown') }}</span>@endif</p>@endforeach
</section>
@if ($next)
<form class="panel" method="POST" action="{{ route('referrals.status', $referral) }}">
    @csrf @method('PUT')
    <h2>{{ __('ui.change_status') }}</h2>
    <div class="fields">
        <x-field name="referral_status" :options="collect($next)->mapWithKeys(fn ($s) => [$s => __('ui.referral_status.'.$s)])" required data-confirm="cancelled" :data-confirm-text="__('ui.confirm_cancel_referral')" />
        <x-field name="status_note" dir="auto" maxlength="500" :hint="__('ui.hints.status_note')" />
        <x-field name="outcome" type="textarea" dir="auto" maxlength="2000" :hint="__('ui.hints.outcome')" wide />
    </div>
    <button class="btn btn-primary mt-3">{{ __('ui.save') }}</button>
</form>
@endif
<x-history :entries="$history" />
@endsection
