@extends('layouts.app')
@php($new = ! $user->exists)
@section('title', $new ? __('ui.add_user') : __('ui.edit_user'))
@section('content')
<div class="page-head"><h1>{{ $new ? __('ui.add_user') : __('ui.edit_user') }}</h1></div>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ __('ui.check_form') }}</div>@endif
<form method="POST" action="{{ $new ? route('users.store') : route('users.update', $user) }}" autocomplete="off">
    @csrf
    @unless ($new) @method('PUT') @endunless
    <section class="panel">
        <div class="fields">
            <x-field name="name" :value="$user->name" dir="auto" maxlength="100" required />
            <x-field name="email" type="email" :value="$user->email" dir="ltr" maxlength="150" required />
            <x-field name="role" :options="__('ui.roles')" :value="$user->roles->first()?->name" required />
            <x-field name="facility_id" :options="$facilities->pluck('name', 'id')" :value="$user->facility_id" :hint="__('ui.facility_hint')" />
            <x-field name="is_active" :options="['1' => __('ui.active'), '0' => __('ui.inactive_state')]" :value="(int) $user->is_active" required data-confirm="0" :data-confirm-text="__('ui.confirm_deactivate')" />
        </div>
        <div class="fields mt-3">
            <x-field name="password" type="password" dir="ltr" autocomplete="new-password" :required="$new" :hint="$new ? __('ui.password_hint') : __('ui.password_keep').' '.__('ui.password_hint')" />
            <x-field name="password_confirmation" type="password" dir="ltr" autocomplete="new-password" :required="$new" />
        </div>
    </section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.save') }}</button><a class="btn btn-quiet" href="{{ route('users') }}">{{ __('ui.cancel') }}</a><small>{{ __('ui.required_note') }}</small></div>
</form>
@endsection
