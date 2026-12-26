<div class="table-responsive"><table class="table table-hover">
    <thead><tr><th>{{ __('ui.fields.referral_no') }}</th>@if ($full)<th>{{ __('ui.fields.patient_no') }}</th><th>{{ __('ui.name') }}</th>@endif<th>{{ __('ui.date') }}</th><th>{{ __('ui.fields.from_facility_id') }}</th><th>{{ __('ui.fields.to_facility_id') }}</th><th>{{ __('ui.fields.referral_reason') }}</th><th>{{ __('ui.status') }}</th></tr></thead>
    <tbody>@foreach ($referrals as $r)
        <tr><td><a href="{{ route('referrals.show', $r) }}"><bdi class="code">{{ $r->referral_no }}</bdi></a></td>
            @if ($full)<td><a href="{{ route('patients.show', $r->patient) }}"><bdi class="code">{{ $r->patient->patient_no }}</bdi></a></td><td><bdi>{{ $r->patient->name }}</bdi></td>@endif
            <td class="text-nowrap">{{ $r->referred_on->format('Y-m-d') }}</td><td>{{ $r->fromFacility->name }}</td><td>{{ $r->toFacility->name }}</td><td><bdi>{{ Str::limit($r->reason, 70) }}</bdi></td>
            <td><span class="badge-status {{ $r->status }}">{{ __("ui.referral_status.$r->status") }}</span></td></tr>
    @endforeach</tbody></table></div>
