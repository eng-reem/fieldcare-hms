@extends('layouts.base')
@section('title', __('ui.sign_in'))
@section('body')
<div class="login">
    <section class="login-intro">
        <div class="login-org"><b>{{ __('ui.org') }}</b><span>{{ __('ui.org_full') }}</span></div>
        <div>
            <h2>{{ __('ui.intro_title') }}</h2>
            <ul>@foreach (__('ui.intro') as $line)<li><i class="bi bi-check2-circle" aria-hidden="true"></i>{{ $line }}</li>@endforeach</ul>
        </div>
        <svg class="pulse" viewBox="0 0 600 80" aria-hidden="true"><path d="M0 40H210l16-26 24 54 22-62 20 44 12-10H600"/></svg>
    </section>
    <main class="login-form">
        <div class="login-lang">@include('layouts.language')</div>
        <form method="POST" action="{{ route('login.store') }}">
            @csrf
            <img src="{{ asset('logo.svg') }}" width="64" height="64" alt="">
            <h1 dir="ltr">FieldCare HMS</h1>
            <p class="text-secondary">{{ __('ui.tagline') }}</p>
            @if (session('expired'))<div class="alert alert-warning" role="alert">{{ session('expired') }}</div>@endif
            @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
            <label class="form-label" for="email">{{ __('ui.email') }}</label>
            <input class="form-control mb-3" id="email" name="email" type="email" dir="ltr" value="{{ old('email') }}" autocomplete="username" required autofocus>
            <label class="form-label" for="password">{{ __('ui.password') }}</label>
            <input class="form-control mb-3" id="password" name="password" type="password" dir="ltr" autocomplete="current-password" required>
            <div class="form-check mb-4"><input class="form-check-input" type="checkbox" name="remember" value="1" id="remember"><label class="form-check-label" for="remember">{{ __('ui.remember') }}</label></div>
            <button class="btn btn-primary w-100">{{ __('ui.sign_in') }}</button>
            <p class="hint">{{ __('ui.sign_in_hint') }}<br>{{ __('ui.demo_notice') }}</p>
        </form>
    </main>
</div>
@endsection
