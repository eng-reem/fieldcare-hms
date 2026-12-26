@extends('layouts.base')
@php
    // key => [icon, permission]. A module becomes a link once its "<key>" route exists.
    $menu = [
        'overview' => ['dashboard' => ['grid-1x2', 'dashboard.view']],
        'records' => ['patients' => ['people', 'patients.view'], 'visits' => ['clipboard2-pulse', 'visits.view'], 'laboratory' => ['droplet-half', 'laboratory.view'],
            'referrals' => ['arrow-left-right', 'referrals.view'], 'diagnoses' => ['journal-medical', 'diagnoses.view']],
        'information' => ['quality' => ['patch-check', 'quality.view'], 'reports' => ['bar-chart', 'reports.view'], 'imports' => ['file-earmark-spreadsheet', 'imports.manage']],
        'system' => ['audit' => ['clock-history', 'audit.view'], 'users' => ['person-gear', 'users.manage'], 'settings' => ['gear', 'settings.manage']],
    ];
    $user = auth()->user();
@endphp
@section('body')
<a class="skip-link" href="#main">{{ __('ui.skip') }}</a>
<div class="shell">
    <aside class="sidebar offcanvas-lg offcanvas-start" id="sidebar" tabindex="-1" aria-label="{{ __('ui.menu') }}">
        <a class="brand" href="{{ route('dashboard') }}">
            <img src="{{ asset('logo.svg') }}" width="40" height="40" alt="">
            <span><b dir="ltr">FieldCare HMS</b><small>{{ __('ui.org') }}</small></span>
        </a>
        <nav>
            @foreach ($menu as $group => $items)
                @php($visible = array_filter($items, fn ($item) => $user->can($item[1])))
                @continue(! $visible)
                <h2>{{ __("ui.nav_groups.$group") }}</h2>
                <ul>
                    @foreach ($visible as $key => [$icon])
                        <li>
                            @if (Route::has($key))
                                <a href="{{ route($key) }}" @class(['nav-item', 'active' => $on = request()->routeIs($key, "$key.*") || ($key === 'diagnoses' && request()->routeIs('medications*'))]) @if ($on) aria-current="page" @endif><i class="bi bi-{{ $icon }}" aria-hidden="true"></i>{{ __("ui.nav.$key") }}</a>
                            @else
                                <span class="nav-item disabled" aria-disabled="true"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i>{{ __("ui.nav.$key") }}<small>{{ __('ui.soon') }}</small></span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </nav>
    </aside>
    <div class="content">
        <header class="topbar">
            <button class="btn btn-quiet d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="{{ __('ui.menu') }}"><i class="bi bi-list" aria-hidden="true"></i></button>
            <span class="place"><i class="bi bi-hospital" aria-hidden="true"></i> {{ $user->facilityLimit() === null ? __('ui.all_facilities') : ($user->facility?->name ?? __('ui.unknown')) }}</span>
            @include('layouts.language')
            <div class="dropdown">
                <button class="btn btn-quiet dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-person-circle" aria-hidden="true"></i> <span class="d-none d-sm-inline" dir="auto">{{ $user->name }}</span></button>
                <div class="dropdown-menu dropdown-menu-end">
                    <div class="px-3 py-2"><b dir="auto">{{ $user->name }}</b><br><small class="text-secondary">{{ $user->getRoleNames()->map(fn ($r) => __("ui.roles.$r"))->join(' · ') }}</small></div>
                    <hr class="dropdown-divider">
                    <a class="dropdown-item" href="{{ route('password') }}"><i class="bi bi-key" aria-hidden="true"></i> {{ __('ui.change_password') }}</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="dropdown-item"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> {{ __('ui.sign_out') }}</button></form>
                </div>
            </div>
        </header>
        <main id="main">@if (session('expired'))<div class="alert alert-warning" role="alert">{{ session('expired') }}</div>@endif @if (session('success'))<div class="alert alert-success" role="status"><i class="bi bi-check-circle" aria-hidden="true"></i> {{ session('success') }}</div>@endif
            @yield('content')</main>
        <footer>{{ __('ui.demo_notice') }}</footer>
    </div>
</div>
@endsection
