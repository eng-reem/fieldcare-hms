{{-- Allergies written in the medical history. They are shown, not compared with the medications. --}}
@props(['patient', 'remind' => false])
@php($allergies = $patient->medicalHistories->where('type', 'allergy')->where('is_current', true))
@if ($allergies->isNotEmpty())
    <div class="alert alert-danger allergies" role="alert"><i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i> <b>{{ __('ui.allergies') }}:</b> @foreach ($allergies as $a)<bdi>{{ $a->description }}</bdi>@if (! $loop->last) · @endif @endforeach</div>
@elseif ($remind)
    <div class="alert alert-info"><i class="bi bi-info-circle" aria-hidden="true"></i> {{ __('ui.no_allergy_recorded') }} @can('visits.manage')<a href="{{ route('patients.history.create', $patient) }}">{{ __('ui.add_history') }}</a>@endcan</div>
@endif
