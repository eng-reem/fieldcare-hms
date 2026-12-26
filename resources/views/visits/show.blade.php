@extends('layouts.app')
@section('title', $visit->visit_no)
@section('content')
<div class="panel patient-head">
    <span class="avatar" aria-hidden="true"><i class="bi bi-clipboard2-pulse"></i></span>
    <div><h1><bdi>{{ $visit->visit_no }}</bdi></h1><x-patient-line :patient="$visit->patient" /></div>
    @if ($visit->triage)<span class="badge-status triage-{{ $visit->triage }}">{{ __('ui.fields.triage') }}: {{ __("ui.triage.$visit->triage") }}</span>@endif
    <span class="badge-status {{ $visit->status }}">{{ __("ui.visit_status.$visit->status") }}</span>
    @if ($canEdit)<a class="btn btn-primary" href="{{ route('visits.edit', $visit) }}"><i class="bi bi-pencil" aria-hidden="true"></i> {{ __('ui.edit') }}</a>@endif
</div>
<x-allergies :patient="$visit->patient" />
@if (! $canEdit && auth()->user()->can('visits.manage'))<div class="alert alert-info">{{ __('ui.read_only_visit', ['facility' => $visit->facility->name]) }}</div>@endif
<section class="panel"><h2>{{ __('ui.sections.visit') }}</h2>
    <dl class="details">
        @foreach (['visit_date' => $visit->visit_date?->format('Y-m-d'), 'visit_time' => substr((string) $visit->visit_time, 0, 5), 'facility_id' => $visit->facility->name, 'department_id' => $visit->department->name, 'visit_type' => __("ui.visit_types.$visit->visit_type"),
            'triage' => $visit->triage ? __("ui.triage.$visit->triage") : null, 'provider_id' => $visit->provider_name, 'treatment_outcome' => $visit->treatment_outcome ? __("ui.outcomes.$visit->treatment_outcome") : null, 'follow_up_date' => $visit->follow_up_date?->format('Y-m-d')] as $field => $value)
            <div><dt>{{ __("ui.fields.$field") }}</dt><dd>@if ($value)<bdi>{{ $value }}</bdi>@else<span class="missing {{ $field === 'visit_date' ? '' : 'optional' }}">{{ __('ui.unknown') }}</span>@endif</dd></div>
        @endforeach
    </dl></section>
<section class="panel"><div class="section-head"><h2>{{ __('ui.vital_signs') }}</h2>@if ($canEdit)<a class="btn btn-quiet" href="{{ route('visits.vitals.create', $visit) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('ui.add_vitals') }}</a>@endif</div>
    @if ($visit->vitalSigns->isEmpty())<p class="empty">{{ __('ui.none_recorded') }}</p>@else @include('visits.vitals-table', ['vitals' => $visit->vitalSigns, 'edit' => $canEdit, 'links' => false]) @endif
</section>
<section class="panel"><h2>{{ __('ui.sections.clinical') }}</h2>
    @foreach (['chief_complaint', 'symptoms', 'clinical_notes'] as $field)
        <h3>{{ __("ui.fields.$field") }}</h3><p class="note-text" dir="auto">@if ($visit->$field){{ $visit->$field }}@else<span class="missing optional">{{ __('ui.unknown') }}</span>@endif</p>
    @endforeach
    <h3>{{ __('ui.fields.diagnoses') }}</h3>
    @forelse ($visit->diagnoses as $d)<p class="mb-1"><bdi>{{ $d->label }}</bdi>@if ($d->is_primary) <span class="badge-status">{{ __('ui.primary') }}</span>@endif @if ($d->diagnosis && $d->documented_text)<br><small class="text-secondary">{{ __('ui.fields.documented_text') }}: <bdi>{{ $d->documented_text }}</bdi></small>@endif @unless ($d->diagnosis?->icd10) <span class="missing">{{ __('ui.no_code') }}</span>@endunless</p>
    @empty<p class="missing {{ $visit->status === 'completed' ? '' : 'optional' }}">{{ __('ui.unknown') }}</p>@endforelse
</section>
<section class="panel"><div class="section-head"><h2>{{ __('ui.prescriptions') }}</h2>@if ($canEdit)<a class="btn btn-quiet" href="{{ route('visits.prescriptions.create', $visit) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('ui.add_prescription') }}</a>@endif</div>
    @forelse ($visit->prescriptions as $rx)
        <div class="entry"><div class="section-head"><span><b><bdi>{{ $rx->prescription_no }}</bdi></b> · {{ $rx->prescribed_on->format('Y-m-d') }} · <bdi>{{ $rx->clinician_name }}</bdi></span>
            @if ($canEdit)<span class="d-flex"><a class="btn btn-quiet" href="{{ route('visits.prescriptions.edit', [$visit, $rx]) }}">{{ __('ui.edit') }}</a>
                <form method="POST" action="{{ route('visits.prescriptions.archive', [$visit, $rx]) }}" data-ask="{{ __('ui.confirm_archive') }}">@csrf @method('DELETE')<button class="btn btn-quiet">{{ __('ui.archive') }}</button></form></span>@endif</div>
            <div class="table-responsive"><table class="table"><thead><tr>@foreach (['medication_id', 'dosage', 'frequency', 'route', 'duration', 'quantity'] as $h)<th>{{ __("ui.fields.$h") }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($rx->items as $item)<tr><td><bdi>{{ $item->medication->label }}</bdi>@if ($item->notes)<br><small class="text-secondary">{{ $item->notes }}</small>@endif</td><td><bdi>{{ $item->dosage }}</bdi></td><td><bdi>{{ $item->frequency }}</bdi></td><td>{{ __("ui.routes.$item->route") }}</td><td><bdi>{{ $item->duration }}</bdi></td><td>{{ $item->quantity ?? '—' }}</td></tr>@endforeach</tbody></table></div>
            @if ($rx->notes)<small>{{ __('ui.fields.notes') }}: <bdi>{{ $rx->notes }}</bdi></small>@endif
        </div>
    @empty<p class="empty">{{ __('ui.none_recorded') }}</p>@endforelse
</section>
@can('referrals.view')
<section class="panel"><div class="section-head"><h2>{{ __('ui.nav.referrals') }}</h2>@if ($canEdit && auth()->user()->can('referrals.manage'))<a class="btn btn-quiet" href="{{ route('referrals.create', $visit) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('ui.add_referral') }}</a>@endif</div>
    @if ($visit->referrals->isEmpty() && $visit->followUps->isEmpty())<p class="empty">{{ __('ui.none_recorded') }}</p>@endif
    @if ($visit->referrals->isNotEmpty()) @include('referrals.table', ['referrals' => $visit->referrals, 'full' => false]) @endif
    @if ($visit->followUps->isNotEmpty())<h3>{{ __('ui.follow_ups') }}</h3>@include('referrals.follow-table', ['followUps' => $visit->followUps, 'full' => false]) @endif
</section>
@endcan
@can('laboratory.view')
<section class="panel"><div class="section-head"><h2>{{ __('ui.laboratory_results') }}</h2>@if ($canEdit && auth()->user()->can('laboratory.manage'))<a class="btn btn-quiet" href="{{ route('laboratory.create', $visit) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('ui.add_lab') }}</a>@endif</div>
    @include('laboratory.table', ['results' => $visit->laboratoryResults, 'full' => false])
</section>
@endcan
<x-history :entries="$history" />
@endsection
