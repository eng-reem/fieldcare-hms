<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DataQualityIssue;
use App\Models\FollowUp;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\Visit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Joins two records of the same person after someone has compared them.
 * Everything moves to the record that is kept; the other one is archived and points to it.
 */
class PatientMerge
{
    /** Information the reviewer chooses for the kept record. Patient ID and MRN always stay. */
    public const FIELDS = ['name_ar', 'name_en', 'national_id', 'date_of_birth', 'reported_age', 'gender', 'nationality', 'marital_status', 'governorate', 'city', 'area', 'address',
        'phone', 'household_size', 'children_count', 'registration_date', 'status', 'notes'];

    private const RECORDS = ['visits' => Visit::class, 'histories' => MedicalHistory::class, 'referrals' => Referral::class, 'follow_ups' => FollowUp::class];

    public function __construct(private QualityChecks $checks) {}

    /** @return array<string, int> */
    public static function counts(Patient $patient): array
    {
        return array_map(fn ($model) => $model::where('patient_id', $patient->id)->count(), self::RECORDS);
    }

    /** @param list<string> $taken Fields whose value comes from the duplicate. */
    public function merge(Patient $keep, Patient $duplicate, array $taken, string $source, string $reason): void
    {
        // The same lock as registration, so that neither record changes in the middle.
        Cache::lock('patient-registry', 30)->block(10, fn () => DB::transaction(function () use ($keep, $duplicate, $taken, $source, $reason) {
            $keep = Patient::lockForUpdate()->findOrFail($keep->id);
            $duplicate = Patient::lockForUpdate()->findOrFail($duplicate->id);
            $user = auth()->id();
            $why = "$reason [$keep->patient_no ← $duplicate->patient_no]";

            $moved = [];
            foreach (self::RECORDS as $name => $model) {
                $records = $model::withTrashed()->where('patient_id', $duplicate->id)->get();
                foreach ($records as $record) {
                    $record->auditReason = $why;
                    $record->update(['patient_id' => $keep->id, 'updated_by' => $user]);
                }
                $moved[$name] = $records->count();
            }
            DataQualityIssue::where('patient_id', $duplicate->id)->where('record_type', '!=', 'patient')->update(['patient_id' => $keep->id]);
            Patient::withTrashed()->where('merged_into_id', $duplicate->id)->update(['merged_into_id' => $keep->id]);

            $keep->auditReason = $why;
            $keep->fill($duplicate->only(array_intersect(self::FIELDS, $taken)))->save();
            $duplicate->auditReason = $why;
            $duplicate->merged_into_id = $keep->id;
            $duplicate->save();
            $duplicate->delete();

            AuditLog::record('merged', $keep, ['new_values' => ['merged_from' => $duplicate->patient_no, 'source_document' => $source] + $moved, 'reason' => $reason]);
            $this->closeIssues($keep, $duplicate, $source, $why);
        }));
    }

    /** Closes the issues that the merge has settled. An issue whose problem is still there stays open. */
    private function closeIssues(Patient $keep, Patient $duplicate, string $source, string $why): void
    {
        $issues = DataQualityIssue::whereIn('status', DataQualityIssue::WAITING)->where('record_type', 'patient')
            ->where(fn ($q) => $q->where('record_id', $duplicate->id)->orWhere(fn ($q) => $q->where('record_id', $keep->id)->where('category', 'duplicate')))->get();
        foreach ($issues as $issue) {
            if (! $this->checks->stillFound($issue)) {
                $issue->update(['status' => 'resolved', 'source_document' => $source, 'resolution_notes' => $why, 'resolved_by' => auth()->id(), 'resolved_at' => now()]);
            }
        }
    }
}
