@props(['patient'])
<small class="text-secondary"><a href="{{ route('patients.show', $patient) }}"><bdi>{{ $patient->patient_no }}</bdi></a> · <bdi>{{ $patient->name }}</bdi>@if ($patient->gender) · {{ __("ui.genders.$patient->gender") }}@endif @if ($patient->age !== null) · {{ __('ui.years', ['n' => $patient->age]) }}@endif {{ $slot }}</small>
