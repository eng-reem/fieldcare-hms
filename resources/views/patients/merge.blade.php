@extends('layouts.app')
@section('title', __('ui.merge_title'))
@php
    $lists = ['gender' => 'genders', 'governorate' => 'governorates', 'nationality' => 'nationalities', 'marital_status' => 'marital_statuses', 'status' => 'patient_statuses'];
    $text = fn ($p, $f) => match (true) { $p->$f === null || $p->$f === '' => null, isset($lists[$f]) => __("ui.$lists[$f].{$p->$f}"), $p->$f instanceof \Carbon\CarbonInterface => $p->$f->format('Y-m-d'), default => (string) $p->$f };
@endphp
@section('content')
<div class="page-head"><div><h1>{{ __('ui.merge_title') }}</h1><x-patient-line :patient="$patient" /></div></div>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first('with') ?: __('ui.check_form') }}</div>@endif
@if (! $other)
    @if ($number)<div class="alert alert-warning" role="alert">{{ __('ui.merge_not_found') }} <a href="{{ route('patients.open', ['patient_no' => $number]) }}">{{ __('ui.open_title') }}</a></div>@endif
    <form class="panel" method="GET"><p>{{ __('ui.merge_text') }}</p><div class="fields"><x-field name="with" :value="$number" dir="ltr" placeholder="FC-000000" maxlength="30" required /></div>
        <button class="btn btn-primary mt-3">{{ __('ui.merge_compare') }}</button></form>
@else
<form method="POST" action="{{ route('patients.merge.store', $patient) }}" data-ask="{{ __('ui.merge_ask', ['old' => $other->patient_no, 'no' => $patient->patient_no]) }}">
    @csrf
    <input type="hidden" name="with" value="{{ $other->patient_no }}">
    @if ($clash = array_filter(['national_id', 'date_of_birth', 'gender'], fn ($f) => $text($patient, $f) !== null && $text($other, $f) !== null && $text($patient, $f) !== $text($other, $f)))
        <div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i> {{ __('ui.merge_ids_differ', ['fields' => collect($clash)->map(fn ($f) => __("ui.fields.$f"))->join(app()->getLocale() === 'ar' ? '، ' : ', ')]) }}</div>
    @endif
    <section class="panel">
        <div class="section-head"><p class="mb-0">{{ __('ui.merge_choose') }}</p><a class="btn btn-quiet" href="{{ route('patients.merge', [$other, 'with' => $patient->patient_no]) }}"><i class="bi bi-arrow-left-right" aria-hidden="true"></i> {{ __('ui.merge_swap') }}</a></div>
        <div class="table-responsive"><table class="table merge">
            <thead><tr><th></th><th>{{ __('ui.merge_keep') }}<br><bdi class="code">{{ $patient->patient_no }}</bdi></th><th>{{ __('ui.merge_archive') }}<br><bdi class="code">{{ $other->patient_no }}</bdi></th></tr></thead>
            <tbody>
                <tr><th>{{ __('ui.fields.mrn') }}</th><td><bdi>{{ $patient->mrn ?? '—' }}</bdi></td><td><bdi>{{ $other->mrn ?? '—' }}</bdi></td></tr>
                <tr><th>{{ __('ui.fields.facility_id') }}</th><td>{{ $patient->facility->name }}</td><td>{{ $other->facility->name }}</td></tr>
                @foreach (\App\Services\PatientMerge::FIELDS as $f)
                    @php([$a, $b] = [$text($patient, $f), $text($other, $f)])
                    @continue($a === null && $b === null)
                    @if ($a === $b)
                        <tr><th>{{ __("ui.fields.$f") }}</th><td colspan="2"><bdi>{{ $a }}</bdi></td></tr>
                    @else
                        {{-- An empty value is offered the other one; the reviewer may still refuse it. --}}
                        @php($choice = old("take.$f", $a === null ? 'duplicate' : 'keep'))
                        <tr class="differs"><th>{{ __("ui.fields.$f") }}</th>
                            @foreach (['keep' => $a, 'duplicate' => $b] as $side => $value)<td><label><input class="form-check-input" type="radio" name="take[{{ $f }}]" value="{{ $side }}" @checked($choice === $side)> @if ($value === null)<span class="missing optional">{{ __('ui.unknown') }}</span>@else<bdi>{{ $value }}</bdi>@endif</label></td>@endforeach</tr>
                    @endif
                @endforeach
                @foreach (array_keys($counts[0]) as $name)<tr><th>{{ __("ui.fields.$name") }}</th><td>{{ $counts[0][$name] }}</td><td>{{ $counts[1][$name] }}</td></tr>@endforeach
            </tbody>
        </table></div>
        <p class="text-secondary mt-2 mb-0">{{ __('ui.merge_result') }}</p>
    </section>
    <section class="panel"><div class="fields">
        <x-field name="source_document" dir="auto" maxlength="255" :hint="__('ui.hints.source')" required />
        <x-field name="reason" :label="__('ui.merge_reason')" dir="auto" maxlength="500" required />
    </div>
    <label class="mt-3"><input class="form-check-input" type="checkbox" name="same_person" value="1" required> {{ __('ui.merge_same') }}</label></section>
    <div class="form-actions"><button class="btn btn-primary">{{ __('ui.merge_do') }}</button><a class="btn btn-quiet" href="{{ route('patients.show', $patient) }}">{{ __('ui.cancel') }}</a></div>
</form>
@endif
@endsection
