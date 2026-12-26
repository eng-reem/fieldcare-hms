@extends('layouts.app')
@section('title', __('ui.change_password'))
@section('content')
<div class="page-head"><h1>{{ __('ui.change_password') }}</h1></div>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ __('ui.check_form') }}</div>@endif
<form method="POST" action="{{ route('password.update') }}">
    @csrf @method('PUT')
    <section class="panel"><div class="fields">
        <x-field name="current_password" type="password" dir="ltr" autocomplete="current-password" required />
        <x-field name="password" type="password" :label="__('ui.new_password')" dir="ltr" autocomplete="new-password" required :hint="__('ui.password_hint')" />
        <x-field name="password_confirmation" type="password" dir="ltr" autocomplete="new-password" required />
    </div><p class="text-secondary mt-3 mb-0">{{ __('ui.password_signs_out') }}</p></section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.save') }}</button><a class="btn btn-quiet" href="{{ route('dashboard') }}">{{ __('ui.cancel') }}</a></div>
</form>
@endsection
