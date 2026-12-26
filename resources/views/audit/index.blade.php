@extends('layouts.app')
@section('title', __('ui.nav.audit'))
@section('content')
<div class="page-head"><div><h1>{{ __('ui.nav.audit') }}</h1><small class="text-secondary">{{ __('ui.records_found', ['n' => number_format($entries->total())]) }} · {{ __('ui.audit_text') }}</small></div></div>
<x-filters :f="$f" :reset="route('audit')" :fields="['q' => ['search', __('ui.visits_search')], 'from' => ['date'], 'to' => ['date'], 'user' => ['select', $staff], 'action' => ['select', __('ui.audit_actions')], 'record' => ['select', __('ui.records')]]" />
<x-history :entries="$entries" :links="$links" :title="__('ui.entries')" />
<div class="pages">{{ $entries->links() }}</div>
@endsection
