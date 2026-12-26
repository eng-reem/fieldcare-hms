{{-- $vitals; $edit shows the correction links; $links shows the visit of each row. --}}
<div class="table-responsive"><table class="table">
    <thead><tr><th>{{ __('ui.fields.measured_at') }}</th>@foreach (['temperature', 'pulse', 'respiratory_rate', 'blood_pressure', 'oxygen_saturation', 'weight', 'height'] as $h)<th>{{ __("ui.fields.$h") }}<br><small><bdi>{{ __("ui.vital_units.$h") }}</bdi></small></th>@endforeach<th>{{ __($links ? 'ui.visit_no' : 'ui.fields.user') }}</th>@if ($edit)<th><span class="visually-hidden">{{ __('ui.actions') }}</span></th>@endif</tr></thead>
    <tbody>@foreach ($vitals as $s)<tr>
        <td class="text-nowrap"><bdi>{{ $s->measured_at->format('Y-m-d H:i') }}</bdi>@if ($s->notes)<br><small class="text-secondary"><bdi>{{ $s->notes }}</bdi></small>@endif</td>
        @foreach (['temperature', 'pulse', 'respiratory_rate'] as $f)<td>{{ $s->$f ?? '—' }}</td>@endforeach
        <td><bdi dir="ltr">{{ $s->systolic ? "$s->systolic/$s->diastolic" : '—' }}</bdi></td>
        @foreach (['oxygen_saturation', 'weight', 'height'] as $f)<td>{{ $s->$f ?? '—' }}</td>@endforeach
        <td>@if ($links)<a href="{{ route('visits.show', $s->visit) }}"><bdi class="code">{{ $s->visit->visit_no }}</bdi></a>@else<bdi>{{ $s->author?->name ?? '—' }}</bdi>@endif</td>
        @if ($edit)<td><span class="d-flex"><a class="btn btn-quiet" href="{{ route('visits.vitals.edit', [$visit, $s]) }}">{{ __('ui.edit') }}</a>
            <form method="POST" action="{{ route('visits.vitals.archive', [$visit, $s]) }}" data-ask="{{ __('ui.confirm_archive_vitals') }}">@csrf @method('DELETE')<button class="btn btn-quiet">{{ __('ui.archive') }}</button></form></span></td>@endif
    </tr>@endforeach</tbody></table></div>
