@php($key = in_array($code = $exception->getStatusCode(), [403, 404, 429, 500], true) ? $code : 'other')
@extends('layouts.base')
@section('title', __("ui.errors.$key.0"))
@section('body')
<main class="error-page">
    <img src="{{ asset('logo.svg') }}" width="56" height="56" alt="">
    <h1>{{ __("ui.errors.$key.0") }}</h1>
    <p>{{ __("ui.errors.$key.1") }}</p>
    <a class="btn btn-primary" href="{{ url('/') }}">{{ __('ui.errors.home') }}</a>
</main>
@endsection
