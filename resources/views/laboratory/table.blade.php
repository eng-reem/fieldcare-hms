@if ($results->isEmpty())<p class="empty">{{ __('ui.none_recorded') }}</p>@else
<div class="table-responsive"><table class="table table-hover">
    <thead><tr><th>{{ __('ui.fields.laboratory_test_id') }}</th>@if ($full)<th>{{ __('ui.fields.patient_no') }}</th><th>{{ __('ui.name') }}</th><th>{{ __('ui.visit_no') }}</th>@endif<th>{{ __('ui.fields.collected_on') }}</th><th>{{ __('ui.fields.result_on') }}</th><th>{{ __('ui.fields.result') }}</th><th>{{ __('ui.fields.reference_range') }}</th><th>{{ __('ui.status') }}</th><th><span class="visually-hidden">{{ __('ui.actions') }}</span></th></tr></thead>
    <tbody>
    @foreach ($results as $r)
        @php($v = $full ? $r->visit : $visit)
        <tr>
            <td>{{ $r->test->name }}<br><small class="text-secondary">{{ __("ui.lab_categories.{$r->test->category}") }}</small></td>
            @if ($full)<td><a href="{{ route('patients.show', $v->patient) }}"><bdi class="code">{{ $v->patient->patient_no }}</bdi></a></td><td><bdi>{{ $v->patient->name }}</bdi></td><td><a href="{{ route('visits.show', $v) }}"><bdi class="code">{{ $v->visit_no }}</bdi></a></td>@endif
            <td class="text-nowrap">{{ $r->collected_on?->format('Y-m-d') ?? '—' }}</td><td class="text-nowrap">{{ $r->result_on?->format('Y-m-d') ?? '—' }}</td>
            <td>@if ($r->result !== null)<bdi dir="auto">{{ $r->result }} {{ $r->unit }}</bdi>@elseif ($r->status === 'completed')<span class="missing">{{ __('ui.unknown') }}</span>@else—@endif</td>
            <td><bdi>{{ $r->reference_range ?? '—' }}</bdi></td>
            <td><span class="badge-status {{ $r->status === 'pending' ? 'open' : $r->status }}">{{ __("ui.lab_status.$r->status") }}</span></td>
            <td>@if (auth()->user()->can('laboratory.manage') && $v->editableBy(auth()->user()))<a href="{{ route('laboratory.edit', [$v, $r]) }}" aria-label="{{ __('ui.edit') }}: {{ $r->test->name }}">{{ __($r->status === 'pending' ? 'ui.enter_result' : 'ui.edit') }}</a>@endif</td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endif
