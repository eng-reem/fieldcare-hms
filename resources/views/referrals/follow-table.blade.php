<div class="table-responsive"><table class="table table-hover">
    <thead><tr><th>{{ __('ui.fields.due_on') }}</th>@if ($full)<th>{{ __('ui.fields.patient_no') }}</th><th>{{ __('ui.name') }}</th>@endif<th>{{ __('ui.from_visit') }}</th><th>{{ __('ui.facility') }}</th><th>{{ __('ui.status') }}</th><th>{{ __('ui.fields.completed_visit_id') }}</th><th><span class="visually-hidden">{{ __('ui.actions') }}</span></th></tr></thead>
    <tbody>@foreach ($followUps as $u)
        <tr><td class="text-nowrap">{{ $u->due_on->format('Y-m-d') }}</td>
            @if ($full)<td><a href="{{ route('patients.show', $u->patient) }}"><bdi class="code">{{ $u->patient->patient_no }}</bdi></a></td><td><bdi>{{ $u->patient->name }}</bdi></td>@endif
            <td><a href="{{ route('visits.show', $u->visit) }}"><bdi class="code">{{ $u->visit->visit_no }}</bdi></a></td><td>{{ $u->visit->facility->name }}</td>
            <td><span class="badge-status {{ $u->overdue ? 'missed' : $u->status }}">{{ __('ui.follow_up_status.'.($u->overdue ? 'overdue' : $u->status)) }}</span></td>
            <td>@if ($u->completedVisit)<a href="{{ route('visits.show', $u->completedVisit) }}"><bdi class="code">{{ $u->completedVisit->visit_no }}</bdi></a>@else—@endif</td>
            <td>@can('referrals.manage')<a href="{{ route('referrals.follow-ups.edit', $u) }}">{{ __('ui.update') }}</a>@endcan</td></tr>
    @endforeach</tbody></table></div>
