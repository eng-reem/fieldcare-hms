@extends('layouts.app')
@section('title', __('ui.nav.quality'))
@section('content')
<div class="page-head"><div><h1>{{ __('ui.nav.quality') }}</h1><small class="text-secondary">{{ __('ui.quality_text') }}</small></div>
    @can('quality.manage')<form method="POST" action="{{ route('quality.run') }}">@csrf<button class="btn btn-primary"><i class="bi bi-search" aria-hidden="true"></i> {{ __('ui.run_checks') }}</button></form>@endcan</div>
<div class="cards">
    @foreach (['open' => 'exclamation-circle', 'under_review' => 'hourglass-split', 'resolved' => 'check-circle', 'cannot_be_verified' => 'question-circle'] as $status => $icon)
        <a @class(['panel stat', 'attention' => $status === 'open' && ($counts[$status] ?? 0)]) href="{{ route('quality', array_filter(['status' => $status, 'facility' => $f['facility']])) }}"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i><div><span>{{ __("ui.issue_status.$status") }}</span><strong>{{ $counts[$status] ?? 0 }}</strong></div></a>
    @endforeach
</div>
<x-filters :f="$f" :reset="route('quality')" :fields="array_filter(['q' => ['search', __('ui.quality_search')], 'category' => ['select', __('ui.issue_categories')], 'rule' => ['select', array_map(fn ($r) => $r[0], __('ui.rules'))],
    'status' => ['select', ['waiting' => __('ui.waiting')] + __('ui.issue_status')], 'assigned' => ['select', __('ui.assigned_options')], 'facility' => $facilities ? ['select', $facilities] : null])" />
<section class="panel">
    @if ($issues->isEmpty())<p class="empty">{{ __('ui.no_data') }}</p>@else
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr>@foreach (['issue_no', 'patient_no', 'category', 'rule', 'details', 'detected_at', 'status', 'assigned_to'] as $h)<th>{{ __("ui.fields.$h") }}</th>@endforeach</tr></thead>
        <tbody>@foreach ($issues as $i)
            <tr><td><a href="{{ route('quality.show', $i) }}"><bdi class="code">{{ $i->issue_no }}</bdi></a></td><td><bdi class="code">{{ $i->patient?->patient_no }}</bdi></td><td>{{ __("ui.issue_categories.$i->category") }}</td><td>{{ __("ui.rules.$i->rule_code.0") }}</td>
                <td>{{ collect($i->details['fields'] ?? [])->map(fn ($n) => __("ui.fields.$n"))->join(app()->getLocale() === 'ar' ? '، ' : ', ') }}</td><td class="text-nowrap">{{ $i->detected_at->format('Y-m-d') }}</td>
                <td><span class="badge-status {{ $i->status }}">{{ __("ui.issue_status.$i->status") }}</span></td><td><bdi>{{ $i->assignee?->name ?? '—' }}</bdi></td></tr>
        @endforeach</tbody></table></div>
    <div class="pages">{{ $issues->links() }}</div>@endif
</section>
@endsection
