{{-- Change history: old value, new value, who, when and why. --}}
@props(['entries', 'title' => null, 'links' => []])
@php
    $lists = ['gender' => 'genders', 'governorate' => 'governorates', 'result_type' => 'result_types', 'nationality' => 'nationalities', 'marital_status' => 'marital_statuses', 'visit_type' => 'visit_types', 'triage' => 'triage', 'treatment_outcome' => 'outcomes', 'type' => 'history_types', 'category' => 'diagnosis_categories'];
    $statuses = ['Patient' => 'patient_statuses', 'Visit' => 'visit_status', 'LaboratoryResult' => 'lab_status', 'Referral' => 'referral_status', 'FollowUp' => 'follow_up_status', 'DataQualityIssue' => 'issue_status'];
    $tables = ['facility_id' => 'facilities', 'from_facility_id' => 'facilities', 'to_facility_id' => 'facilities', 'department_id' => 'departments', 'from_department_id' => 'departments', 'to_department_id' => 'departments', 'provider_id' => 'users', 'clinician_id' => 'users', 'assigned_to' => 'users', 'resolved_by' => 'users', 'laboratory_test_id' => 'laboratory_tests'];
    $names = [];
    $show = function ($entry, $field, $value) use ($lists, $statuses, $tables, &$names) {
        if ($value === null || $value === '') {
            return __('ui.empty_value');
        }
        $list = $field === 'status' ? ($statuses[$entry->record_type] ?? null) : ($lists[$field] ?? null);
        if ($field === 'category' && $entry->record_type === 'LaboratoryTest') {
            $list = 'lab_categories';
        } elseif ($field === 'type' && $entry->record_type === 'Facility') {
            $list = 'facility_types';
        }
        if ($list) {
            return __("ui.$list.$value");
        }
        if (in_array($field, ['patient_id', 'merged_into_id'], true)) {
            return $names[$field][$value] ??= DB::table('patients')->where('id', $value)->value('patient_no');
        }
        if ($table = $tables[$field] ?? null) {
            $names[$table] ??= DB::table($table)->pluck($table === 'users' ? 'name' : 'name_'.app()->getLocale(), 'id');

            return $names[$table][$value] ?? $value;
        }

        return is_bool($value) || in_array($field, ['is_active', 'is_current', 'is_sensitive'], true) ? __($value ? 'ui.yes' : 'ui.no') : $value;
    };
@endphp
<section class="panel" id="history">
    <h2>{{ $title ?? __('ui.history') }}</h2>
    @forelse ($entries as $entry)
        <div class="entry">
            <div><b>{{ __("ui.audit_actions.$entry->action") }}</b> @if ($entry->record_type) · {{ __("ui.records.$entry->record_type") }}@endif @if ($link = $links["$entry->record_type:$entry->record_id"] ?? null) @if ($link[1])<a href="{{ $link[1] }}"><bdi>{{ $link[0] }}</bdi></a>@else<bdi>{{ $link[0] }}</bdi>@endif @endif · <bdi>{{ $entry->user?->name ?? __('ui.system_user') }}</bdi> · <bdi>{{ $entry->created_at->format('Y-m-d H:i') }}</bdi></div>
            @if ($entry->old_values !== null || $entry->action === 'updated')
                <ul>@foreach ($entry->new_values ?? [] as $field => $value)<li>{{ __('ui.fields.'.($entry->record_type === 'Referral' && $field === 'reason' ? 'referral_reason' : $field)) }}: <bdi class="old">{{ $show($entry, $field, $entry->old_values[$field] ?? null) }}</bdi> <i class="bi bi-arrow-{{ app()->getLocale() === 'ar' ? 'left' : 'right' }}" aria-label="→"></i> <bdi class="multi">{{ $show($entry, $field, $value) }}</bdi></li>@endforeach</ul>
            @endif
            @if (in_array($entry->action, ['exported', 'imported', 'merged', 'backup', 'restored']))<ul>@foreach ($entry->new_values ?? [] as $field => $value)<li>{{ __("ui.fields.$field") }}: <bdi>{{ $value }}</bdi></li>@endforeach</ul>@endif
            @if ($entry->reason)<small>{{ __('ui.fields.reason') }}: <bdi>{{ $entry->reason }}</bdi></small>@endif
        </div>
    @empty
        <p class="empty">{{ __('ui.no_history') }}</p>
    @endforelse
</section>
