<?php

namespace App\Services;

use App\Models\DataQualityIssue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Finds missing, inconsistent and duplicate information.
 * The checks only write issues. They never change a medical record.
 */
class QualityChecks
{
    /** rule => [category, record type] */
    public const RULES = [
        'PAT_MISSING_DEMOGRAPHICS' => ['missing', 'patient'], 'PAT_MISSING_MRN' => ['missing', 'patient'], 'PAT_INVALID_DOB' => ['discrepancy', 'patient'],
        'PAT_AGE_MISMATCH' => ['discrepancy', 'patient'], 'PAT_DUPLICATE_NATIONAL_ID' => ['duplicate', 'patient'], 'PAT_POSSIBLE_DUPLICATE' => ['duplicate', 'patient'],
        'PAT_INCONSISTENT' => ['discrepancy', 'patient'], 'VIS_MISSING_DATE' => ['missing', 'visit'], 'VIS_ARCHIVED_PATIENT' => ['discrepancy', 'visit'],
        'VIS_MISSING_DIAGNOSIS_CODE' => ['missing', 'visit'], 'VIS_DATE_CONFLICT' => ['discrepancy', 'visit'], 'LAB_MISSING_RESULT' => ['missing', 'laboratory_result'],
        'LAB_DATE_CONFLICT' => ['discrepancy', 'laboratory_result'], 'REF_DATE_CONFLICT' => ['discrepancy', 'referral'],
    ];

    /** The reviewer decides: two real people can share a name and a birthday, so these stay closed once resolved. */
    public const JUDGEMENT = ['PAT_POSSIBLE_DUPLICATE'];

    /** @return array{new: int, reopened: int} */
    public function run(): array
    {
        return Cache::lock('quality-checks', 120)->block(5, fn () => DB::transaction(function () {
            $known = DataQualityIssue::all()->keyBy('fingerprint');
            $last = (int) substr((string) DataQualityIssue::max('issue_no'), 3);
            $new = $reopened = 0;
            foreach (self::RULES as $rule => [$category, $type]) {
                foreach ($this->find($rule) as $row) {
                    $fingerprint = sha1("$rule|$type|$row->id");
                    $details = array_filter(['fields' => $row->fields ?? [], 'others' => $row->others ?? []]);
                    if (! $issue = $known[$fingerprint] ?? null) {
                        DataQualityIssue::create(['issue_no' => sprintf('DQ-%06d', ++$last), 'patient_id' => $row->patient_id, 'record_type' => $type, 'record_id' => $row->id, 'rule_code' => $rule,
                            'category' => $category, 'details' => $details, 'fingerprint' => $fingerprint, 'detected_at' => now(), 'status' => 'open']);
                        $new++;
                    } elseif ($issue->status === 'resolved' && ! in_array($rule, self::JUDGEMENT, true)) {
                        $issue->auditReason = __('ui.found_again');
                        $issue->update(['status' => 'open', 'details' => $details, 'detected_at' => now(), 'resolved_by' => null, 'resolved_at' => null]);
                        $reopened++;
                    }
                }
            }

            return compact('new', 'reopened');
        }));
    }

    public function stillFound(DataQualityIssue $issue): bool
    {
        return $this->find($issue->rule_code)->contains('id', $issue->record_id);
    }

    /** @return Collection<int, object> id, patient_id, and optionally fields and others (patient numbers) */
    private function find(string $rule): Collection
    {
        $today = CarbonImmutable::today();
        $patients = fn () => DB::table('patients as p')->whereNull('p.deleted_at')->select('p.*', 'p.id as patient_id')->orderBy('p.id');
        $visits = fn () => DB::table('visits as v')->join('patients as p', 'p.id', '=', 'v.patient_id')->whereNull('v.deleted_at')->where('v.status', '!=', 'cancelled')->orderBy('v.id');
        $labs = fn () => DB::table('laboratory_results as l')->join('visits as v', 'v.id', '=', 'l.visit_id')->whereNull('l.deleted_at')->whereNull('v.deleted_at')
            ->where('l.status', '!=', 'cancelled')->select('l.*', 'v.patient_id', 'v.visit_date')->orderBy('l.id');
        $day = fn (?string $d) => $d === null ? null : substr($d, 0, 10);
        $with = function ($row, array $fields, array $others = []) {
            $row->fields = $fields;
            $row->others = $others;

            return $row;
        };
        // Same value on several patients: each one is reported, together with the numbers of the others.
        $groups = fn (Collection $rows, callable $key, array $fields) => $rows->groupBy($key)->filter(fn ($g) => $g->count() > 1)
            ->map(fn ($g) => $with($g->first(), $fields, $g->skip(1)->pluck('patient_no')->values()->all()))->values();
        $badBirth = fn ($p) => $p->date_of_birth && ($day($p->date_of_birth) > $day($p->registration_date) || $day($p->date_of_birth) > $today->toDateString()
            || $day($p->date_of_birth) < CarbonImmutable::parse($p->registration_date)->subYears(120)->toDateString());

        return match ($rule) {
            'PAT_MISSING_DEMOGRAPHICS' => $patients()->where(fn ($q) => $q->whereNull('gender')->orWhereNull('date_of_birth')->orWhereNull('governorate')->orWhere(fn ($n) => $n->whereNull('name_ar')->whereNull('name_en')))->get()
                ->map(fn ($p) => $with($p, array_values(array_filter([$p->name_ar || $p->name_en ? null : 'name', ...array_map(fn ($f) => $p->$f === null ? $f : null, ['date_of_birth', 'gender', 'governorate'])])))),
            'PAT_MISSING_MRN' => $patients()->whereNull('mrn')->get()->map(fn ($p) => $with($p, ['mrn'])),
            'PAT_INVALID_DOB' => $patients()->whereNotNull('date_of_birth')->get()->filter($badBirth)->map(fn ($p) => $with($p, ['date_of_birth'])),
            'PAT_AGE_MISMATCH' => $patients()->whereNotNull('date_of_birth')->whereNotNull('reported_age')->get()
                ->filter(fn ($p) => ! $badBirth($p) && abs((int) CarbonImmutable::parse($p->date_of_birth)->diffInYears(CarbonImmutable::parse($p->registration_date)) - $p->reported_age) > 1)->map(fn ($p) => $with($p, ['reported_age', 'date_of_birth'])),
            'PAT_DUPLICATE_NATIONAL_ID' => $groups($patients()->whereNotNull('national_id')->get(), fn ($p) => $p->national_id, ['national_id']),
            'PAT_POSSIBLE_DUPLICATE' => $groups($patients()->whereNotNull('name_key')->where('name_key', '!=', '')->whereNotNull('date_of_birth')->get(), fn ($p) => $p->name_key.'|'.$day($p->date_of_birth), ['name', 'date_of_birth']),
            'PAT_INCONSISTENT' => $patients()->where(fn ($q) => $q->whereColumn('children_count', '>=', 'household_size')->orWhere('status', 'deceased'))->get()
                ->map(fn ($p) => $with($p, array_merge($p->household_size !== null && $p->children_count >= $p->household_size ? ['household_size', 'children_count'] : [], $this->visitAfterDeath($p) ? ['status', 'visit_date'] : [])))
                ->filter(fn ($p) => $p->fields),
            'VIS_MISSING_DATE' => $visits()->whereNull('v.visit_date')->select('v.id', 'v.patient_id')->get()->map(fn ($v) => $with($v, ['visit_date'])),
            'VIS_ARCHIVED_PATIENT' => $visits()->whereNotNull('p.deleted_at')->select('v.id', 'v.patient_id')->get(),
            'VIS_MISSING_DIAGNOSIS_CODE' => $visits()->where('v.status', 'completed')->select('v.id', 'v.patient_id')
                ->where(fn ($q) => $q->whereNotExists(fn ($d) => $d->from('visit_diagnoses as vd')->whereColumn('vd.visit_id', 'v.id'))
                    ->orWhereExists(fn ($d) => $d->from('visit_diagnoses as vd')->leftJoin('diagnoses as d', 'd.id', '=', 'vd.diagnosis_id')->whereColumn('vd.visit_id', 'v.id')->whereNull('d.icd10_code_id')))
                ->get()->map(fn ($v) => $with($v, ['diagnoses'])),
            // An invalid date of birth is already its own issue, so it is not reported again for every visit.
            'VIS_DATE_CONFLICT' => $visits()->whereNotNull('v.visit_date')->select('v.id', 'v.patient_id', 'v.visit_date', 'p.date_of_birth', 'p.registration_date')->get()
                ->filter(fn ($v) => $day($v->visit_date) < $day($v->registration_date) || ($v->date_of_birth && ! $badBirth($v) && $day($v->visit_date) < $day($v->date_of_birth)))->map(fn ($v) => $with($v, ['visit_date', 'registration_date'])),
            'LAB_MISSING_RESULT' => $labs()->where(fn ($q) => $q->where(fn ($q) => $q->where('l.status', 'completed')->whereNull('l.result_numeric')->whereNull('l.result_text'))
                ->orWhere(fn ($q) => $q->where('l.status', 'pending')->where(DB::raw('coalesce(l.collected_on, v.visit_date)'), '<', $today->subDays(7)->toDateString())))->get()->map(fn ($l) => $with($l, ['result'])),
            'LAB_DATE_CONFLICT' => $labs()->get()->filter(fn ($l) => ($l->result_on && $l->collected_on && $day($l->result_on) < $day($l->collected_on)) || ($l->collected_on && $l->visit_date && $day($l->collected_on) < $day($l->visit_date)))
                ->map(fn ($l) => $with($l, ['collected_on', 'result_on'])),
            'REF_DATE_CONFLICT' => DB::table('referrals as r')->join('visits as v', 'v.id', '=', 'r.visit_id')->whereNull('r.deleted_at')->where('r.status', '!=', 'cancelled')->select('r.id', 'r.patient_id', 'r.referred_on', 'r.follow_up_date', 'v.visit_date')->get()
                ->filter(fn ($r) => ($r->visit_date && $day($r->referred_on) < $day($r->visit_date)) || ($r->follow_up_date && $day($r->follow_up_date) < $day($r->referred_on)))->map(fn ($r) => $with($r, ['referred_on', 'follow_up_date'])),
        };
    }

    /** A visit later than the day the patient was marked as deceased, as recorded in the audit log. */
    private function visitAfterDeath(object $p): bool
    {
        if ($p->status !== 'deceased') {
            return false;
        }
        $marked = DB::table('audit_logs')->where('record_type', 'Patient')->where('record_id', $p->id)->where('new_values', 'like', '%"status":"deceased"%')->max('created_at');

        return $marked && DB::table('visits')->where('patient_id', $p->id)->whereNull('deleted_at')->where('status', '!=', 'cancelled')->where('visit_date', '>', substr($marked, 0, 10).' 23:59:59')->exists();
    }
}
