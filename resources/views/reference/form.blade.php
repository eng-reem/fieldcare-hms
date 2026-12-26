@extends('layouts.app')
@php([$dx, $new] = [$list === 'diagnoses', ! $item->exists])
@section('title', $new ? __($dx ? 'ui.add_reference_diagnosis' : 'ui.add_medication') : $item->name)
@section('content')
<div class="page-head"><h1>{{ $new ? __($dx ? 'ui.add_reference_diagnosis' : 'ui.add_medication') : $item->name }}</h1></div>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ __('ui.check_form') }}</div>@endif
<form method="POST" action="{{ $new ? route("$list.store") : route("$list.update", $item) }}">
    @csrf
    @unless ($new) @method('PUT') @endunless
    <section class="panel"><div class="fields">
        <x-field name="name_en" :label="__('ui.fields.name_en_only')" :value="$item->name_en" dir="ltr" required />
        <x-field name="name_ar" :label="__('ui.fields.name_ar_only')" :value="$item->name_ar" dir="rtl" />
        @if ($dx)
            <x-field name="icd_code" :value="$item->icd10?->code" dir="ltr" placeholder="A00.0" maxlength="6" required :hint="__('ui.hints.icd')" />
            <x-field name="icd_title" dir="ltr" :hint="__('ui.hints.icd_title')" />
            <x-field name="category" :options="__('ui.diagnosis_categories')" :value="$item->category" required />
        @else
            @foreach (['code', 'form', 'strength'] as $name)<x-field :name="$name" :value="$item->$name" dir="auto" />@endforeach
        @endif
        <x-field name="is_active" :label="__('ui.fields.state')" :options="['1' => __('ui.active'), '0' => __('ui.inactive_state')]" :value="(int) $item->is_active" required :hint="__('ui.hints.inactive')" />
    </div></section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.save') }}</button><a class="btn btn-quiet" href="{{ route($list) }}">{{ __('ui.cancel') }}</a></div>
</form>
@endsection
