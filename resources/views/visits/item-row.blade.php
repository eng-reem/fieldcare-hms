<div class="row-item" data-row>
    <x-field name="items[{{ $i }}][medication_id]" :options="$medications" :value="$row['medication_id'] ?? null" />
    @foreach (['dosage' => 60, 'frequency' => 60] as $name => $max)<x-field name="items[{{ $i }}][{{ $name }}]" :value="$row[$name] ?? null" dir="auto" :maxlength="$max" />@endforeach
    <x-field name="items[{{ $i }}][route]" :options="__('ui.routes')" :value="$row['route'] ?? null" />
    <x-field name="items[{{ $i }}][duration]" :value="$row['duration'] ?? null" dir="auto" maxlength="40" />
    <x-field name="items[{{ $i }}][quantity]" type="number" min="1" :value="$row['quantity'] ?? null" />
    <x-field name="items[{{ $i }}][notes]" :label="__('ui.fields.item_notes')" :value="$row['notes'] ?? null" dir="auto" maxlength="255" />
    <button type="button" class="btn btn-quiet" data-remove aria-label="{{ __('ui.remove_row') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
</div>
