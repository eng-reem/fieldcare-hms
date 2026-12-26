@extends('layouts.app')
@php
    $new = ! $item->exists;
    $title = $new ? __(['facilities' => 'ui.add_facility', 'departments' => 'ui.add_department', 'tests' => 'ui.add_test'][$list]) : $item->name;
    $keys = array_values(array_filter([$facility, $new ? null : $item]));
    $yesNo = ['1' => __('ui.yes'), '0' => __('ui.no')];
@endphp
@section('title', $title)
@section('content')
<div class="page-head"><div><h1>{{ $title }}</h1>@if ($facility)<small class="text-secondary">{{ $facility->name }}</small>@endif</div></div>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ __('ui.check_form') }}</div>@endif
<form method="POST" action="{{ route("settings.$list.".($new ? 'store' : 'update'), $keys) }}">
    @csrf
    @unless ($new) @method('PUT') @endunless
    <section class="panel"><div class="fields">
        @if ($new)<x-field name="code" dir="ltr" maxlength="20" pattern="[A-Z0-9\-]+" required :hint="__('ui.hints.code')" />
        @else<div class="field"><label for="code">{{ __('ui.fields.code') }}</label><input class="form-control" id="code" dir="ltr" value="{{ $item->code }}" disabled></div>@endif
        <x-field name="name_en" :label="__('ui.fields.name_en_only')" :value="$item->name_en" dir="ltr" maxlength="150" required />
        <x-field name="name_ar" :label="__('ui.fields.name_ar_only')" :value="$item->name_ar" dir="rtl" maxlength="150" required />
        @if ($list === 'facilities')
            <x-field name="facility_type" :options="__('ui.facility_types')" :value="$item->type" required />
            <x-field name="governorate" :options="__('ui.governorates')" :value="$item->governorate" required />
        @elseif ($list === 'tests')
            <x-field name="lab_category" :label="__('ui.fields.category')" :options="__('ui.lab_categories')" :value="$item->category" required />
            <x-field name="result_type" :options="__('ui.result_types')" :value="$item->result_type" required />
            <x-field name="unit" :value="$item->unit" dir="ltr" maxlength="30" />
            <x-field name="reference_range" :value="$item->reference_range" dir="ltr" maxlength="60" />
            <x-field name="is_sensitive" :options="$yesNo" :value="(int) $item->is_sensitive" required :hint="__('ui.hints.sensitive')" />
        @endif
        <x-field name="is_active" :label="__('ui.fields.state')" :options="['1' => __('ui.active'), '0' => __('ui.inactive_state')]" :value="(int) $item->is_active" required :hint="__('ui.hints.inactive')" />
    </div></section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.save') }}</button><a class="btn btn-quiet" href="{{ route('settings') }}">{{ __('ui.cancel') }}</a><small>{{ __('ui.required_note') }}</small></div>
</form>
@endsection
