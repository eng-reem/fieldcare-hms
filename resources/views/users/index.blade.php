@extends('layouts.app')
@section('title', __('ui.nav.users'))
@section('content')
<div class="page-head"><h1>{{ __('ui.nav.users') }}</h1><a class="btn btn-primary" href="{{ route('users.create') }}"><i class="bi bi-person-plus" aria-hidden="true"></i> {{ __('ui.add_user') }}</a></div>
<section class="panel">
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>{{ __('ui.fields.name') }}</th><th>{{ __('ui.fields.email') }}</th><th>{{ __('ui.fields.role') }}</th><th>{{ __('ui.facility') }}</th><th>{{ __('ui.fields.is_active') }}</th><th><span class="visually-hidden">{{ __('ui.actions') }}</span></th></tr></thead>
        <tbody>
        @foreach ($users as $u)
            <tr>
                <td><bdi>{{ $u->name }}</bdi></td><td><bdi>{{ $u->email }}</bdi></td>
                <td>{{ $u->roles->map(fn ($r) => __("ui.roles.$r->name"))->join(' · ') ?: __('ui.unknown') }}</td>
                <td>{{ $u->facilityLimit() === null ? __('ui.all_facilities') : ($u->facility?->name ?? __('ui.unknown')) }}</td>
                <td><span class="badge-status {{ $u->is_active ? '' : 'inactive' }}">{{ __($u->is_active ? 'ui.active' : 'ui.inactive_state') }}</span></td>
                <td class="text-end"><a href="{{ route('users.edit', $u) }}" aria-label="{{ __('ui.edit') }}: {{ $u->name }}">{{ __('ui.edit') }}</a></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    <div class="pages">{{ $users->links() }}</div>
</section>
@endsection
