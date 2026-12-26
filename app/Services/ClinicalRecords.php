<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\FollowUp;
use App\Models\LaboratoryResult;
use App\Models\LaboratoryTest;
use App\Models\Prescription;
use App\Models\Referral;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Saves visits and prescriptions together with their lines, and records changes to the lines. */
class ClinicalRecords
{
    public function visit(Visit $visit, array $diagnoses): void
    {
        $this->numbered($visit, 'visit_no', 'V', function () use ($visit, $diagnoses) {
            if ($visit->status !== 'cancelled' && $visit->isDirty(['visit_date', 'visit_time', 'department_id', 'status'])
                && Visit::where('patient_id', $visit->patient_id)->whereKeyNot($visit->id)->whereDate('visit_date', $visit->visit_date)->where('visit_time', 'like', $visit->visit_time.'%')
                    ->where('department_id', $visit->department_id)->where('status', '!=', 'cancelled')->exists()) {
                throw ValidationException::withMessages(['visit_time' => __('ui.duplicate_visit')]);
            }
            $visit->save();
            if ($visit->wasRecentlyCreated || $visit->wasChanged(['follow_up_date', 'status'])) {
                $this->followUp($visit);
            }
            $rows = array_map(fn ($d, $i) => ['diagnosis_id' => $d['diagnosis_id'] ?? null, 'documented_text' => $d['documented_text'] ?? null, 'is_primary' => (int) ($i === 0)], $diagnoses, array_keys($diagnoses));
            $this->lines($visit, 'diagnoses', $rows, fn () => $visit->diagnoses()->with('diagnosis.icd10')->get()
                ->map(fn ($d) => collect([$d->diagnosis?->icd10?->code, $d->diagnosis?->name_en, $d->documented_text ? "\"$d->documented_text\"" : null])->filter()->join(' ')));
        });
    }

    public function referral(Referral $referral): void
    {
        $this->numbered($referral, 'referral_no', 'REF', fn () => $referral->save());
    }

    /** Keeps the appointment in step with the follow-up date of the visit. An attended one is not touched. */
    private function followUp(Visit $visit): void
    {
        $due = $visit->status === 'cancelled' ? null : $visit->follow_up_date;
        $open = $visit->followUps()->whereIn('status', ['scheduled', 'missed'])->latest('id')->first();
        if ($due && ! $open && ! $visit->followUps()->where('status', 'attended')->exists()) {
            FollowUp::create(['patient_id' => $visit->patient_id, 'visit_id' => $visit->id, 'due_on' => $due, 'status' => 'scheduled', 'created_by' => auth()->id(), 'updated_by' => auth()->id()]);
        } elseif ($open && ! $due) {
            $open->update(['status' => 'cancelled', 'updated_by' => auth()->id()]);
        } elseif ($open && ! $open->due_on->isSameDay($due)) {
            $open->update(['due_on' => $due, 'status' => 'scheduled', 'updated_by' => auth()->id()]);
        }
    }

    public function prescription(Prescription $prescription, array $items): void
    {
        $this->numbered($prescription, 'prescription_no', 'RX', function () use ($prescription, $items) {
            $prescription->save();
            $rows = array_map(fn ($i) => collect($i)->only('medication_id', 'dosage', 'frequency', 'route', 'duration', 'quantity', 'notes')->all(), $items);
            $this->lines($prescription, 'items', $rows, fn () => $prescription->items()->with('medication')->orderBy('id')->get()
                ->map(fn ($i) => collect(["{$i->medication->name_en} {$i->medication->strength}", $i->dosage, $i->frequency, $i->route, $i->duration, $i->quantity, $i->notes])->filter()->join(', ')));
        });
    }

    /** Validates and saves a visit. The form and the Excel import both use it. */
    public function enterVisit(Visit $visit, array $input, User $user): Visit
    {
        $new = ! $visit->exists;
        $patient = $visit->patient;
        $departments = self::departments($user, $visit);
        $list = fn (string $name) => Rule::in(config("fieldcare.$name"));
        $input['diagnoses'] = self::rows($input['diagnoses'] ?? null);
        $validator = Validator::make($input, [
            'visit_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'visit_time' => ['required', 'date_format:H:i'],
            'department_id' => ['required', Rule::in($departments->modelKeys())],
            'visit_type' => ['required', $list('visit_types')],
            'triage' => ['nullable', $list('triage')],
            'provider_id' => ['nullable', 'required_without:provider_name', Rule::in(self::clinicians($user, $visit->provider_id)->keys())],
            'provider_name' => ['nullable', 'string', 'max:100'],
            'visit_status' => ['required', $list('visit_status')],
            'chief_complaint' => ['nullable', 'string', 'max:2000'],
            'symptoms' => ['nullable', 'string', 'max:4000'],
            'clinical_notes' => ['nullable', 'string', 'max:10000'],
            'treatment_outcome' => ['nullable', $list('outcomes')],
            'follow_up_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:visit_date'],
            'reason' => ['nullable', 'string', 'max:500'],
            'diagnoses' => ['array', 'max:20'],
            'diagnoses.*' => ['array'],
            'diagnoses.*.diagnosis_id' => ['nullable', 'required_without:diagnoses.*.documented_text', 'distinct', Rule::exists('diagnoses', 'id')->withoutTrashed()],
            'diagnoses.*.documented_text' => ['nullable', 'string', 'max:255'],
        ]);
        $validator->after(function ($v) use ($input, $visit, $patient, $new) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $date = ($input['visit_date'] ?? null);
            if ($visit->visit_date?->toDateString() !== $date) {
                if ($patient->date_of_birth && $date < $patient->date_of_birth->toDateString()) {
                    $v->errors()->add('visit_date', __('ui.visit_before_birth'));
                } elseif ($date < $patient->registration_date->toDateString()) {
                    $v->errors()->add('visit_date', __('ui.visit_before_registration', ['date' => $patient->registration_date->toDateString()]));
                }
            }
            if (($input['visit_status'] ?? null) === 'completed' && ($new || $visit->status !== 'completed') && ! ($input['diagnoses'] ?? null)) {
                $v->errors()->add('visit_status', __('ui.completed_needs_diagnosis'));
            }
        });
        $data = $validator->validate();

        $visit->fill(collect($data)->only('visit_date', 'visit_time', 'department_id', 'visit_type', 'triage', 'chief_complaint', 'symptoms', 'clinical_notes', 'treatment_outcome', 'follow_up_date')->all()
            + ['status' => $data['visit_status'], 'facility_id' => $departments->find($data['department_id'])->facility_id]
            + self::clinician($data, 'provider'));
        if ($visit->visit_time === substr((string) $visit->getRawOriginal('visit_time'), 0, 5)) {
            $visit->visit_time = $visit->getRawOriginal('visit_time');
        }
        $visit->auditReason = $data['reason'] ?? null;
        $this->visit($visit, array_values($data['diagnoses'] ?? []));

        return $visit;
    }

    /** Validates and saves a laboratory test. The form and the Excel import both use it. */
    public function enterResult(Visit $visit, ?LaboratoryResult $result, array $input, User $user): LaboratoryResult
    {
        $tests = self::tests($user);
        $test = $result ? $result->test : $tests->find(is_scalar(($input['laboratory_test_id'] ?? null)) ? ($input['laboratory_test_id'] ?? null) : null);
        $done = ($input['lab_status'] ?? null) === 'completed';
        $validator = Validator::make($input, [
            'laboratory_test_id' => $result ? ['exclude'] : ['required', Rule::in($tests->modelKeys())],
            'lab_status' => ['required', Rule::in(config('fieldcare.lab_status'))],
            'collected_on' => [$done ? 'required' : 'nullable', 'date_format:Y-m-d', 'before_or_equal:today', ...($visit->visit_date ? ['after_or_equal:'.$visit->visit_date->toDateString()] : [])],
            'result_on' => [$done ? 'required' : 'nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:collected_on'],
            'result' => [$done ? 'required' : 'nullable', 'string', 'max:2000', ...($test?->result_type === 'numeric' ? ['regex:/^[<>]?\s*\d{1,11}(\.\d{1,3})?$/'] : [])],
            'unit' => ['nullable', 'string', 'max:30'],
            'reference_range' => ['nullable', 'string', 'max:60'],
            'facility_id' => ['nullable', Rule::exists('facilities', 'id')],
            'notes' => ['nullable', 'string', 'max:2000'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], ['result.regex' => __('ui.numeric_result')]);
        $validator->after(function ($v) use ($input) {
            if (($input['lab_status'] ?? null) === 'pending' && (filled($input['result'] ?? null) || filled($input['result_on'] ?? null))) {
                $v->errors()->add('lab_status', __('ui.pending_with_result'));
            }
        });
        $data = $validator->validate();

        $value = $data['result'] ?? null;
        $numeric = $value !== null && $test->result_type === 'numeric';
        $new = ! $result;
        $result ??= new LaboratoryResult(['visit_id' => $visit->id, 'laboratory_test_id' => $test->id, 'created_by' => $user->id]);
        $result->fill([
            'status' => $data['lab_status'], 'collected_on' => $data['collected_on'] ?? null, 'result_on' => $data['result_on'] ?? null,
            'result_operator' => $numeric && in_array($value[0], ['<', '>'], true) ? $value[0] : null,
            'result_numeric' => $numeric ? trim($value, '<> ') : null,
            'result_text' => $numeric ? null : $value,
            // Kept with the result, so later changes to the test list do not alter old results.
            'unit' => $data['unit'] ?? ($new ? $test->unit : null), 'reference_range' => $data['reference_range'] ?? ($new ? $test->reference_range : null),
            'facility_id' => $data['facility_id'] ?? null, 'notes' => $data['notes'] ?? null, 'updated_by' => $user->id,
        ]);
        if ($numeric && $result->getRawOriginal('result_numeric') !== null && (float) $result->getRawOriginal('result_numeric') === (float) $result->result_numeric) {
            $result->result_numeric = $result->getRawOriginal('result_numeric');
        }
        $result->auditReason = $data['reason'] ?? null;
        $result->save();

        return $result;
    }

    public static function departments(User $user, Visit $visit)
    {
        $limit = $user->facilityLimit();

        return Department::with('facility')->when($limit !== null, fn ($q) => $q->where('facility_id', $limit))
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $visit->getOriginal('department_id')))->orderBy('facility_id')->orderBy('id')->get();
    }

    public static function clinicians(User $user, ?int $current)
    {
        $list = User::clinicians($user->facilityLimit())->pluck('name', 'id');

        return $current && ! $list->has($current) ? $list->put($current, User::find($current)->name) : $list;
    }

    /** Drops rows that were left completely empty. */
    public static function rows(mixed $rows): array
    {
        return array_filter(is_array($rows) ? $rows : [], fn ($r) => ! is_array($r) || array_filter($r, fn ($v) => $v !== null && $v !== ''));
    }

    public static function tests(User $user)
    {
        return LaboratoryTest::where('is_active', true)->when(! $user->can('laboratory.sensitive'), fn ($q) => $q->where('is_sensitive', false))->get();
    }

    /** Name of the clinician: the chosen account, or the name written on the paper form. */
    public static function clinician(array $data, string $prefix): array
    {
        $id = $data["{$prefix}_id"] ?? null;

        return ["{$prefix}_id" => $id, "{$prefix}_name" => $id ? User::find($id)->name : ($data["{$prefix}_name"] ?? null)];
    }

    private function numbered(Model $record, string $column, string $prefix, callable $save): void
    {
        Cache::lock("number-$prefix", 15)->block(10, fn () => DB::transaction(function () use ($record, $column, $prefix, $save) {
            if (! $record->exists) {
                $last = (int) substr((string) $record->newQueryWithoutScopes()->max($column), strlen($prefix) + 1);
                $record->$column = sprintf('%s-%06d', $prefix, $last + 1);
                $record->created_by = auth()->id();
            }
            $record->updated_by = auth()->id();
            $save();
        }));
    }

    /** Replaces the lines when they differ. The audit log keeps the full earlier text. */
    private function lines(Model $record, string $relation, array $rows, callable $describe): void
    {
        $columns = array_keys($rows[0] ?? []);
        $current = $record->$relation()->reorder('id')->get()->map(fn ($l) => array_map('strval', $l->only($columns)))->all();
        if ($rows && $current === array_map(fn ($r) => array_map('strval', $r), $rows) || ! $rows && ! $current) {
            return;
        }
        $before = $describe()->join("\n") ?: null;
        $record->$relation()->delete();
        $record->$relation()->createMany($rows);
        AuditLog::record('updated', $record, ['old_values' => [$relation => $before], 'new_values' => [$relation => $describe()->join("\n") ?: null], 'reason' => $record->auditReason]);
    }
}
