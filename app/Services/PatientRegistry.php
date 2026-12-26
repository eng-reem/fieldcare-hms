<?php

namespace App\Services;

use App\Models\Patient;
use App\Support\ArabicName;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Saves patients. Duplicate checks look across the whole organisation, not only the user's facility.
 * Saving is one at a time, so two clerks cannot register the same National ID or number together.
 */
class PatientRegistry
{
    /** @return Collection<int, Patient> Possible duplicates that need confirmation; empty when the patient was saved. */
    public function save(Patient $patient, bool $confirmed): Collection
    {
        return Cache::lock('patient-registry', 15)->block(10, function () use ($patient, $confirmed) {
            if ($patient->national_id && $patient->isDirty('national_id')) {
                $other = Patient::withTrashed()->with('facility')->where('national_id', $patient->national_id)->whereKeyNot($patient->id)
                    ->where(fn ($q) => $q->whereNull('merged_into_id')->orWhere('merged_into_id', '!=', $patient->id ?? 0))->first();
                if ($other) {
                    $other = $other->mergedInto ?? $other;
                    throw ValidationException::withMessages(['national_id' => __('ui.duplicate_national_id', ['no' => $other->patient_no, 'facility' => $other->facility->name])]);
                }
            }
            $similar = $patient->isDirty(['name_ar', 'name_en', 'date_of_birth']) ? $this->similar($patient) : collect();
            if ($similar->isNotEmpty() && ! $confirmed) {
                return $similar;
            }
            if ($similar->isNotEmpty()) {
                $patient->auditReason = trim($patient->auditReason.' ['.$similar->pluck('patient_no')->prepend('Not a duplicate of:')->join(' ').']');
            }
            if (! $patient->exists) {
                $last = max((int) substr((string) Patient::withTrashed()->max('patient_no'), 3), (int) substr((string) Patient::withTrashed()->max('mrn'), 4));
                $patient->patient_no = sprintf('FC-%06d', $last + 1);
                $patient->mrn = sprintf('MRN-%06d', $last + 1);
            }
            $patient->save();

            return collect();
        });
    }

    /**
     * Same first and last name with the same date of birth, or the same full name with
     * a date of birth that is missing or less than a year apart.
     */
    private function similar(Patient $patient): Collection
    {
        $keys = fn (Patient $p) => array_filter([ArabicName::normalise($p->name_ar), ArabicName::normalise($p->name_en)]);
        $short = fn (Patient $p) => array_filter([$p->name_ar ? ArabicName::shortKey($p->name_ar) : null, $p->name_en ? ArabicName::shortKey($p->name_en) : null]);
        $born = $patient->date_of_birth;

        return Patient::withTrashed()->with('facility')->whereNull('merged_into_id')->whereKeyNot($patient->id)
            ->where(fn ($q) => $q->where('name_key', $patient->nameKey())
                ->when($patient->name_en, fn ($q, $name) => $q->orWhere('name_en', $name))
                ->when($born, fn ($q) => $q->orWhereDate('date_of_birth', $born->toDateString())))
            ->get()
            ->filter(function (Patient $p) use ($patient, $keys, $short, $born) {
                if ($born && $p->date_of_birth?->isSameDay($born)) {
                    return (bool) array_intersect($short($p), $short($patient));
                }

                return array_intersect($keys($p), $keys($patient)) && (! $born || ! $p->date_of_birth || abs($p->date_of_birth->diffInDays($born)) < 366);
            })->take(5)->values();
    }
}
