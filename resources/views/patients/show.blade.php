@extends('layouts.app')
@section('title', $patient->patient_no)
@php
    $lists = ['gender' => 'genders', 'governorate' => 'governorates', 'nationality' => 'nationalities', 'marital_status' => 'marital_statuses', 'status' => 'patient_statuses'];
    $facilityNames = \App\Models\Facility::all()->pluck('name', 'id');
    $show = fn ($field, $value) => match (true) {
        $value === null || $value === '' => null,
        isset($lists[$field]) => __("ui.$lists[$field].$value"),
        $field === 'facility_id' => $facilityNames[$value] ?? $value,
        $value instanceof \Carbon\CarbonInterface => $value->format('Y-m-d'),
        default => $value,
    };
    $sections = [
        'identification' => ['name_ar', 'name_en', 'national_id', 'mrn', 'date_of_birth', 'reported_age', 'gender', 'nationality'],
        'demographics' => ['governorate', 'city', 'area', 'address', 'phone', 'marital_status', 'household_size', 'children_count'],
        'additional' => ['registration_date', 'facility_id', 'notes'],
    ];
@endphp
@section('content')
<div class="panel patient-head">
    <span class="avatar" aria-hidden="true"><i class="bi bi-person"></i></span>
    <div>
        <h1><bdi>{{ $patient->name }}</bdi></h1>
        <span><bdi class="code">{{ $patient->patient_no }}</bdi> · <bdi class="code">{{ $patient->mrn ?? 'MRN: '.__('ui.unknown') }}</bdi>@if ($patient->gender) · {{ __("ui.genders.$patient->gender") }}@endif @if ($patient->age !== null) · {{ __('ui.years', ['n' => $patient->age]) }}@endif</span>
    </div>
    <span class="badge-status {{ $patient->status }}">{{ __("ui.patient_statuses.$patient->status") }}</span>
    @can('visits.view')<a class="btn btn-quiet" href="{{ route('patients.summary', $patient) }}"><i class="bi bi-printer" aria-hidden="true"></i> {{ __('ui.summary') }}</a>@endcan
    @can('patients.merge')<a class="btn btn-quiet" href="{{ route('patients.merge', $patient) }}"><i class="bi bi-intersect" aria-hidden="true"></i> {{ __('ui.merge') }}</a>@endcan
    @can('patients.manage')<a class="btn btn-primary" href="{{ route('patients.edit', $patient) }}"><i class="bi bi-pencil" aria-hidden="true"></i> {{ __('ui.edit') }}</a>@endcan
</div>
@can('visits.view')<x-allergies :patient="$patient" />@endcan
@if ($missing = $patient->missingFields())
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> {{ __('ui.missing_fields', ['fields' => collect($missing)->map(fn ($m) => __("ui.fields.$m"))->join(app()->getLocale() === 'ar' ? '، ' : ', ')]) }}</div>
@endif
<ul class="nav tabs" role="tablist">
    @foreach (['overview', ...(auth()->user()->can('visits.view') ? ['timeline', 'vital_signs', 'medical_history', 'diagnoses', 'prescriptions'] : []), ...(auth()->user()->can('laboratory.view') ? ['laboratory'] : []), ...(auth()->user()->can('referrals.view') ? ['referrals'] : [])] as $tab)
        <li role="presentation"><button @class(['active' => $loop->first]) id="tab-{{ $tab }}" data-bs-toggle="tab" data-bs-target="#pane-{{ $tab }}" type="button" role="tab" aria-controls="pane-{{ $tab }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ __("ui.tabs.$tab") }}</button></li>
    @endforeach
</ul>
<div class="tab-content">
<div class="tab-pane active" id="pane-overview" role="tabpanel" aria-labelledby="tab-overview">
@foreach ($sections as $section => $fields)
    <section class="panel">
        <h2>{{ __("ui.sections.$section") }}</h2>
        <dl class="details">@foreach ($fields as $field)<div><dt>{{ __("ui.fields.$field") }}</dt><dd>@if (($v = $show($field, $patient->$field)) !== null)<bdi>{{ $v }}</bdi>@else<span class="missing {{ in_array($field, $patient->missingFields()) ? '' : 'optional' }}">{{ __('ui.unknown') }}</span>@endif</dd></div>@endforeach</dl>
    </section>
@endforeach
</div>
@can('visits.view')
<div class="tab-pane" id="pane-timeline" role="tabpanel" aria-labelledby="tab-timeline"><section class="panel">
    <div class="section-head"><h2>{{ __('ui.tabs.timeline') }}</h2>@can('visits.manage')<a class="btn btn-primary" href="{{ route('visits.create', $patient) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('ui.add_visit') }}</a>@endcan</div>
    <ol class="timeline">
    @foreach ($visits as $v)
        <li>
            <div class="when">@if ($v->visit_date){{ $v->visit_date->format('Y-m-d') }}@else<span class="missing">{{ __('ui.no_date') }}</span>@endif</div>
            <div><a href="{{ route('visits.show', $v) }}"><b><bdi>{{ $v->visit_no }}</bdi></b></a> · {{ __("ui.visit_types.$v->visit_type") }} · {{ $v->department->name }} · {{ $v->facility->name }} <span class="badge-status {{ $v->status }}">{{ __("ui.visit_status.$v->status") }}</span>@if ($v->triage) <span class="badge-status triage-{{ $v->triage }}">{{ __("ui.triage.$v->triage") }}</span>@endif
                @if ($v->diagnoses->isNotEmpty())<div><i class="bi bi-journal-medical" aria-label="{{ __('ui.fields.diagnoses') }}"></i> {{ $v->diagnoses->pluck('label')->join(' · ') }}</div>@endif
                @if ($v->prescriptions->isNotEmpty())<div><i class="bi bi-capsule" aria-label="{{ __('ui.prescriptions') }}"></i> {{ $v->prescriptions->flatMap->items->map(fn ($i) => $i->medication->name)->join(' · ') }}</div>@endif
                @if ($v->laboratoryResults->isNotEmpty())<div><i class="bi bi-droplet-half" aria-label="{{ __('ui.laboratory_results') }}"></i> {{ $v->laboratoryResults->map(fn ($r) => $r->test->name.': '.($r->result !== null ? "\u{2066}$r->result $r->unit\u{2069}" : __("ui.lab_status.$r->status")))->join(' · ') }}</div>@endif
            </div>
        </li>
    @endforeach
        <li><div class="when">{{ $patient->registration_date->format('Y-m-d') }}</div><div>{{ __('ui.registered_at', ['facility' => $patient->facility->name]) }}</div></li>
    </ol>
</section></div>
<div class="tab-pane" id="pane-vital_signs" role="tabpanel" aria-labelledby="tab-vital_signs"><section class="panel"><h2>{{ __('ui.vital_signs') }}</h2>
    @php($vitals = $visits->flatMap(fn ($v) => $v->vitalSigns->each->setRelation('visit', $v))->sortByDesc('measured_at'))
    @if ($vitals->isEmpty())<p class="empty">{{ __('ui.none_recorded') }}</p>@else @include('visits.vitals-table', ['edit' => false, 'links' => true]) @endif
</section></div>
<div class="tab-pane" id="pane-medical_history" role="tabpanel" aria-labelledby="tab-medical_history"><section class="panel">
    <div class="section-head"><h2>{{ __('ui.tabs.medical_history') }}</h2>@can('visits.manage')<a class="btn btn-quiet" href="{{ route('patients.history.create', $patient) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('ui.add_history') }}</a>@endcan</div>
    @forelse ($patient->medicalHistories as $h)
        <div class="entry section-head"><div><b>{{ __("ui.history_types.$h->type") }}</b>@if ($h->onset_date) · {{ $h->onset_date->format('Y-m-d') }}@endif <span class="badge-status {{ $h->is_current ? '' : 'inactive' }}">{{ __($h->is_current ? 'ui.current' : 'ui.past') }}</span><p class="note-text mb-0" dir="auto">{{ $h->description }}</p></div>
            @can('visits.manage')<a href="{{ route('patients.history.edit', [$patient, $h]) }}">{{ __('ui.edit') }}</a>@endcan</div>
    @empty<p class="empty">{{ __('ui.none_recorded') }}</p>@endforelse
</section></div>
<div class="tab-pane" id="pane-diagnoses" role="tabpanel" aria-labelledby="tab-diagnoses"><section class="panel">
    @php($rows = $visits->flatMap(fn ($v) => $v->diagnoses->map(fn ($d) => [$v, $d])))
    @if ($rows->isEmpty())<p class="empty">{{ __('ui.none_recorded') }}</p>@else
    <div class="table-responsive"><table class="table"><thead><tr><th>{{ __('ui.date') }}</th><th>{{ __('ui.fields.diagnosis_id') }}</th><th>{{ __('ui.fields.documented_text') }}</th><th>{{ __('ui.visit_no') }}</th></tr></thead>
        <tbody>@foreach ($rows as [$v, $d])<tr><td class="text-nowrap">{{ $v->visit_date?->format('Y-m-d') ?? __('ui.no_date') }}</td><td>{{ $d->diagnosis?->label ?? '—' }}</td><td><bdi>{{ $d->documented_text ?? '—' }}</bdi></td><td><a href="{{ route('visits.show', $v) }}"><bdi class="code">{{ $v->visit_no }}</bdi></a></td></tr>@endforeach</tbody></table></div>@endif
</section></div>
<div class="tab-pane" id="pane-prescriptions" role="tabpanel" aria-labelledby="tab-prescriptions"><section class="panel">
    @php($rows = $visits->flatMap(fn ($v) => $v->prescriptions->flatMap(fn ($rx) => $rx->items->map(fn ($i) => [$v, $rx, $i]))))
    @if ($rows->isEmpty())<p class="empty">{{ __('ui.none_recorded') }}</p>@else
    <div class="table-responsive"><table class="table"><thead><tr><th>{{ __('ui.date') }}</th>@foreach (['medication_id', 'dosage', 'frequency', 'route', 'duration'] as $h)<th>{{ __("ui.fields.$h") }}</th>@endforeach<th>{{ __('ui.visit_no') }}</th></tr></thead>
        <tbody>@foreach ($rows as [$v, $rx, $i])<tr><td class="text-nowrap">{{ $rx->prescribed_on->format('Y-m-d') }}</td><td><bdi>{{ $i->medication->label }}</bdi></td><td><bdi>{{ $i->dosage }}</bdi></td><td><bdi>{{ $i->frequency }}</bdi></td><td>{{ __("ui.routes.$i->route") }}</td><td><bdi>{{ $i->duration }}</bdi></td><td><a href="{{ route('visits.show', $v) }}"><bdi class="code">{{ $v->visit_no }}</bdi></a></td></tr>@endforeach</tbody></table></div>@endif
</section></div>
@endcan
@can('laboratory.view')
<div class="tab-pane" id="pane-laboratory" role="tabpanel" aria-labelledby="tab-laboratory"><section class="panel">
    @php($visits->each(fn ($v) => $v->setRelation('patient', $patient)->laboratoryResults->each->setRelation('visit', $v)))
    @include('laboratory.table', ['results' => $visits->flatMap->laboratoryResults, 'full' => true])
</section></div>
@endcan
@can('referrals.view')
<div class="tab-pane" id="pane-referrals" role="tabpanel" aria-labelledby="tab-referrals"><section class="panel">
    <h2>{{ __('ui.referrals') }}</h2>
    @if ($patient->referrals->isEmpty())<p class="empty">{{ __('ui.none_recorded') }}</p>@else @include('referrals.table', ['referrals' => $patient->referrals->sortByDesc('referred_on'), 'full' => false]) @endif
    <h2 class="mt-4">{{ __('ui.follow_ups') }}</h2>
    @if ($patient->followUps->isEmpty())<p class="empty">{{ __('ui.none_recorded') }}</p>@else @include('referrals.follow-table', ['followUps' => $patient->followUps->sortByDesc('due_on'), 'full' => false]) @endif
</section></div>
@endcan
</div>
@if ($history !== null)<x-history :entries="$history" />@endif
@endsection
