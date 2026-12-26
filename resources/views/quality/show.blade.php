@extends('layouts.app')
@section('title', $issue->issue_no)
@php
    $user = auth()->user();
    $p = $issue->patient;
    $visit = match ($issue->record_type) { 'visit' => $record, 'laboratory_result' => $record?->visit, default => null };
    // Corrections happen on the record itself, so they pass its checks and its change history.
    $edit = ! $record || $record->trashed() ? null : match ($issue->record_type) {
        'patient' => $user->can('patients.manage') ? route('patients.edit', $p) : null,
        'visit' => ! $p->trashed() && $visit->editableBy($user) ? route('visits.edit', $visit) : null,
        'laboratory_result' => $visit->editableBy($user) && ($user->can('laboratory.sensitive') || ! $record->test->is_sensitive) ? route('laboratory.edit', [$visit, $record]) : null,
        'referral' => $record->editableBy($user) ? route('referrals.edit', $record) : null,
    };
    $values = $record ? collect($issue->details['fields'] ?? [])->mapWithKeys(fn ($f) => [$f => match ($f) { 'diagnoses' => $record->diagnoses->map(fn ($d) => $d->label)->join(' · '), 'registration_date' => $p?->registration_date,
        'status' => __('ui.patient_statuses.'.$p?->status), 'visit_date' => $visit?->visit_date, 'gender' => $record->gender ? __("ui.genders.$record->gender") : null, 'governorate' => $record->governorate ? __("ui.governorates.$record->governorate") : null, default => $record->$f }]) : collect();
@endphp
@section('content')
<div class="panel patient-head">
    <span class="avatar" aria-hidden="true"><i class="bi bi-patch-exclamation"></i></span>
    <div><h1>{{ __("ui.rules.$issue->rule_code.0") }}</h1><small class="text-secondary"><bdi>{{ $issue->issue_no }}</bdi> · {{ __("ui.issue_categories.$issue->category") }} · {{ __('ui.fields.detected_at') }} {{ $issue->detected_at->format('Y-m-d') }}</small></div>
    <span class="badge-status {{ $issue->status }}">{{ __("ui.issue_status.$issue->status") }}</span>
</div>
<section class="panel">
    <h2>{{ __('ui.what_was_found') }}</h2><p>{{ __("ui.rules.$issue->rule_code.1") }}</p>
    <dl class="details">
        <div><dt>{{ __('ui.fields.patient_id') }}</dt><dd>@if ($p && ! $p->trashed() && $user->can('patients.view'))<a href="{{ route('patients.show', $p) }}"><bdi>{{ $p->patient_no }}</bdi></a> <bdi>{{ $p->name }}</bdi>@else<bdi>{{ $p?->patient_no }}</bdi>@endif</dd></div>
        @if ($visit)<div><dt>{{ __('ui.fields.visit_id') }}</dt><dd><a href="{{ route('visits.show', $visit) }}"><bdi>{{ $visit->visit_no }}</bdi></a></dd></div>@endif
        @if ($issue->record_type === 'referral' && $record)<div><dt>{{ __('ui.fields.referral_no') }}</dt><dd><a href="{{ route('referrals.show', $record) }}"><bdi>{{ $record->referral_no }}</bdi></a></dd></div>@endif
        @if ($issue->record_type === 'laboratory_result' && $record && ($user->can('laboratory.sensitive') || ! $record->test->is_sensitive))<div><dt>{{ __('ui.fields.laboratory_test_id') }}</dt><dd>{{ $record->test->name }}</dd></div>@endif
        @foreach ($values as $field => $value)
            <div><dt>{{ __("ui.fields.$field") }}</dt><dd>@if ($value !== null && $value !== '')<bdi>{{ $value instanceof \Carbon\CarbonInterface ? $value->format('Y-m-d') : $value }}</bdi>@else<span class="missing">{{ __('ui.unknown') }}</span>@endif</dd></div>
        @endforeach
        @if ($others = $issue->details['others'] ?? [])<div><dt>{{ __('ui.other_records') }}</dt><dd>@foreach ($others as $no)<a href="{{ $user->facilityLimit() === null || \App\Models\Patient::visibleTo($user)->where('patient_no', $no)->exists() ? route('patients.show', $no) : route('patients.open', ['patient_no' => $no]) }}"><bdi>{{ $no }}</bdi></a> @endforeach</dd></div>@endif
    </dl>
    @if ($others && $p && ! $p->trashed() && $user->can('patients.merge'))@foreach ($others as $no)<a class="btn btn-quiet mt-3" href="{{ route('patients.merge', [$p, 'with' => $no]) }}"><i class="bi bi-intersect" aria-hidden="true"></i> {{ __('ui.merge_with', ['no' => $no]) }}</a>@endforeach @endif
    <div @class(['alert mt-3', 'alert-warning' => $found, 'alert-success' => ! $found])>{{ __($found ? 'ui.problem_there' : 'ui.problem_gone') }}</div>
    @if ($edit)<a class="btn btn-quiet" href="{{ $edit }}"><i class="bi bi-pencil" aria-hidden="true"></i> {{ __('ui.correct_record') }}</a><small class="text-secondary">{{ __('ui.correct_hint') }}</small>@endif
</section>
@if ($statuses)
<form class="panel" method="POST" action="{{ route('quality.update', $issue) }}">
    @csrf @method('PUT')
    <h2>{{ __('ui.verification') }}</h2>
    <div class="fields">
        <x-field name="issue_status" :options="Arr::only(__('ui.issue_status'), $statuses)" :value="$issue->status" required />
        @can('quality.manage')<x-field name="assigned_to" :options="$staff" :value="$issue->assigned_to" />@endcan
        <x-field name="source_document" :value="$issue->source_document" dir="auto" maxlength="255" :hint="__('ui.hints.source')" />
        <x-field name="resolution_notes" type="textarea" :value="$issue->resolution_notes" dir="auto" maxlength="2000" wide />
    </div>
    <button class="btn btn-primary mt-3">{{ __('ui.save') }}</button>
</form>
@elseif ($issue->resolution_notes)
<section class="panel"><h2>{{ __('ui.verification') }}</h2><p class="note-text" dir="auto">{{ $issue->resolution_notes }}</p><small>{{ __('ui.fields.source_document') }}: <bdi>{{ $issue->source_document ?? '—' }}</bdi></small></section>
@endif
@if ($issue->resolver)<p class="text-secondary">{{ __('ui.resolved_line', ['name' => $issue->resolver->name, 'date' => $issue->resolved_at->format('Y-m-d H:i')]) }}</p>@endif
<x-history :entries="$history" />
@endsection
