<div class="row-item" data-row>
    <x-field name="diagnoses[{{ $i }}][diagnosis_id]" :options="$diagnoses" :value="$row['diagnosis_id'] ?? null" />
    <x-field name="diagnoses[{{ $i }}][documented_text]" :value="$row['documented_text'] ?? null" dir="auto" maxlength="255" />
    <button type="button" class="btn btn-quiet" data-remove aria-label="{{ __('ui.remove_row') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
</div>
