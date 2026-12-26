<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DataQualityIssue;
use App\Models\Department;
use App\Models\Diagnosis;
use App\Models\Facility;
use App\Models\FollowUp;
use App\Models\LaboratoryResult;
use App\Models\LaboratoryTest;
use App\Models\MedicalHistory;
use App\Models\Medication;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\Referral;
use App\Models\User;
use App\Models\Visit;
use App\Models\VitalSign;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $limit = $user->facilityLimit();
        $f = $this->filters($request, ['q', 'from', 'to', 'user', 'action', 'record']);
        $staff = User::when($limit !== null, fn ($q) => $q->where('facility_id', $limit))->orderBy('name')->pluck('name', 'id');
        $entries = AuditLog::with('user')->when($limit !== null, fn ($q) => $q->whereIn('user_id', $staff->keys()))
            ->when($f['q'], function ($q, $v) {
                $patients = Patient::withTrashed()->search($v)->pluck('id');
                $visits = Visit::withTrashed()->where(fn ($q) => $q->whereIn('patient_id', $patients)->orWhere('visit_no', strtoupper($v)))->select('id');
                $q->where(fn ($q) => $q->where(fn ($q) => $q->where('record_type', 'Patient')->whereIn('record_id', $patients))->orWhere(fn ($q) => $q->where('record_type', 'Visit')->whereIn('record_id', $visits)));
            })
            ->when($f['from'], fn ($q, $v) => $q->where('created_at', '>=', $v))->when($f['to'], fn ($q, $v) => $q->where('created_at', '<=', "$v 23:59:59"))
            ->when($f['user'], fn ($q, $v) => $q->where('user_id', $v))->when($f['action'], fn ($q, $v) => $q->where('action', $v))->when($f['record'], fn ($q, $v) => $q->where('record_type', $v))
            ->latest('id')->paginate(30)->withQueryString();

        return view('audit.index', ['f' => $f, 'staff' => $staff, 'entries' => $entries, 'links' => $this->links($entries->getCollection(), $user)]);
    }

    /** @return array<string, array{0: string, 1: ?string}> "Type:id" => [number, address when the user may open it] */
    private function links($entries, User $user): array
    {
        $links = [];
        $seen = Patient::visibleTo($user)->select('patients.id');
        foreach ($entries->whereNotNull('record_id')->groupBy('record_type') as $type => $group) {
            $ids = $group->pluck('record_id')->unique();
            $visit = fn ($r) => [$r->visit->visit_no, route('visits.show', $r->visit->visit_no)];
            $links += match ($type) {
                'Patient' => $this->label($type, Patient::withTrashed()->whereKey($ids)->get(), fn ($p) => [$p->patient_no, (clone $seen)->where('patients.id', $p->id)->exists() ? route('patients.show', $p->patient_no) : null]),
                'Visit' => $this->label($type, Visit::withTrashed()->whereKey($ids)->get(), fn ($v) => [$v->visit_no, (clone $seen)->where('patients.id', $v->patient_id)->exists() ? route('visits.show', $v->visit_no) : null]),
                'Prescription' => $this->label($type, Prescription::withTrashed()->with('visit')->whereHas('visit', fn ($q) => $q->whereIn('patient_id', $seen))->whereKey($ids)->get(), $visit),
                'VitalSign' => $this->label($type, VitalSign::withTrashed()->with('visit')->whereHas('visit', fn ($q) => $q->whereIn('patient_id', $seen))->whereKey($ids)->get(), $visit),
                'LaboratoryResult' => $this->label($type, LaboratoryResult::withTrashed()->with('visit')->whereHas('visit', fn ($q) => $q->whereIn('patient_id', $seen))->whereKey($ids)->get(), $visit),
                'Referral' => $this->label($type, Referral::withTrashed()->whereKey($ids)->get(), fn ($r) => [$r->referral_no, null]),
                'FollowUp' => $this->label($type, FollowUp::withTrashed()->with('patient')->whereKey($ids)->get(), fn ($r) => [$r->patient->patient_no, null]),
                'MedicalHistory' => $this->label($type, MedicalHistory::withTrashed()->with(['patient' => fn ($q) => $q->withTrashed()])->whereKey($ids)->get(), fn ($r) => [$r->patient->patient_no, null]),
                'DataQualityIssue' => $this->label($type, DataQualityIssue::whereKey($ids)->get(), fn ($r) => [$r->issue_no, null]),
                'Diagnosis' => $this->label($type, Diagnosis::withTrashed()->whereKey($ids)->get(), fn ($r) => [$r->name, null]),
                'Medication' => $this->label($type, Medication::whereKey($ids)->get(), fn ($r) => [$r->name, null]),
                'Facility' => $this->label($type, Facility::whereKey($ids)->get(), fn ($r) => [$r->name, null]),
                'Department' => $this->label($type, Department::whereKey($ids)->get(), fn ($r) => [$r->name, null]),
                'LaboratoryTest' => $this->label($type, LaboratoryTest::whereKey($ids)->get(), fn ($r) => [$r->name, null]),
                'User' => $this->label($type, User::whereKey($ids)->get(), fn ($r) => [$r->name, null]),
                default => [],
            };
        }

        return $links;
    }

    private function label(string $type, $records, callable $make): array
    {
        return $records->mapWithKeys(fn ($r) => ["$type:$r->id" => $make($r)])->all();
    }
}
