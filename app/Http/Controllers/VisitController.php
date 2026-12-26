<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Diagnosis;
use App\Models\Facility;
use App\Models\Medication;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use App\Models\Visit;
use App\Services\ClinicalRecords;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VisitController extends Controller
{
    private const FILTERS = ['q', 'from', 'to', 'facility', 'department', 'visit_type', 'triage', 'status'];

    public function index(Request $request)
    {
        $f = $this->filters($request, self::FILTERS);
        $limit = $request->user()->facilityLimit();

        return view('visits.index', [
            'f' => $f,
            'visits' => $this->query($f, $request->user())->paginate(20)->withQueryString(),
            'facilities' => $limit === null ? Facility::all() : null,
            'departments' => Department::when($limit !== null, fn ($q) => $q->where('facility_id', $limit))->orderBy('id')->get()->pluck('name', 'code'),
        ]);
    }

    /** The filtered list, for the screen and for the Excel file. */
    private function query(array $f, User $user)
    {
        return Visit::with('patient', 'facility', 'department', 'diagnoses.diagnosis.icd10')->visibleTo($user)
            ->when($f['q'], fn ($q, $v) => $q->where(fn ($q) => $q->where('visit_no', strtoupper($v))->orWhereIn('patient_id', Patient::search($v)->select('id'))))
            ->when($f['from'], fn ($q, $v) => $q->where('visit_date', '>=', $v))->when($f['to'], fn ($q, $v) => $q->where('visit_date', '<=', $v))
            ->when($f['facility'], fn ($q, $v) => $q->where('facility_id', $v))
            ->when($f['department'], fn ($q, $v) => $q->whereHas('department', fn ($d) => $d->where('code', $v)))
            ->when($f['visit_type'], fn ($q, $v) => $q->where('visit_type', $v))->when($f['triage'], fn ($q, $v) => $q->where('triage', $v))->when($f['status'], fn ($q, $v) => $q->where('status', $v))
            ->orderByRaw('visit_date is not null')->latest('visit_date')->latest('visit_time')->latest('id');
    }

    public function export(Request $request)
    {
        $f = $this->filters($request, self::FILTERS);

        return $this->download('visits', ['visit_no', 'patient_no', 'mrn', 'name', 'visit_date', 'visit_time', 'facility_id', 'department_id', 'visit_type', 'triage', 'provider_id', 'visit_status', 'chief_complaint', 'symptoms', 'clinical_notes', 'diagnoses', 'treatment_outcome', 'follow_up_date'], $f,
            $this->query($f, $request->user()), fn (Visit $v) => [$v->visit_no, $v->patient->patient_no, $v->patient->mrn, $v->patient->name, $v->visit_date?->toDateString(), substr((string) $v->visit_time, 0, 5), $v->facility->name, $v->department->name, __("ui.visit_types.$v->visit_type"), $v->triage ? __("ui.triage.$v->triage") : null, $v->provider_name,
                __("ui.visit_status.$v->status"), $v->chief_complaint, $v->symptoms, $v->clinical_notes, $v->diagnoses->map(fn ($d) => $d->label)->join('; '), $v->treatment_outcome ? __("ui.outcomes.$v->treatment_outcome") : null, $v->follow_up_date?->toDateString()]);
    }

    public function show(Request $request, Visit $visit)
    {
        $user = $request->user();
        $visit->load(['patient.medicalHistories', 'vitalSigns.author', 'facility', 'department', 'diagnoses.diagnosis.icd10', 'prescriptions.items.medication', 'laboratoryResults' => fn ($q) => $q->visibleTo($user)->with('test', 'facility'), 'referrals' => fn ($q) => $q->with('fromFacility', 'toFacility'), 'followUps.visit.facility', 'followUps.completedVisit']);
        $records = ['Visit' => [$visit->id], 'VitalSign' => $visit->vitalSigns()->withTrashed()->pluck('id'), 'Prescription' => $visit->prescriptions()->withTrashed()->pluck('id'), 'LaboratoryResult' => $visit->laboratoryResults->pluck('id')];

        return view('visits.show', [
            'visit' => $visit,
            'canEdit' => $visit->editableBy($user),
            'history' => AuditLog::with('user')->where(function ($q) use ($records) {
                foreach ($records as $type => $ids) {
                    $q->orWhere(fn ($q) => $q->where('record_type', $type)->whereIn('record_id', $ids));
                }
            })->latest('id')->limit(100)->get(),
        ]);
    }

    public function create(Request $request, Patient $patient)
    {
        $user = $request->user();
        abort_if($user->facilityLimit() === 0, 403);

        return $this->form($request, new Visit(['patient_id' => $patient->id, 'visit_date' => today(), 'visit_time' => now()->format('H:i'), 'status' => 'open',
            'visit_type' => $patient->visits()->exists() ? 'follow_up' : 'new', 'provider_id' => $user->hasRole('medical_staff') ? $user->id : null]));
    }

    public function edit(Request $request, Visit $visit)
    {
        abort_unless($visit->editableBy($request->user()), 403);

        return $this->form($request, $visit);
    }

    public function store(Request $request, Patient $patient, ClinicalRecords $records)
    {
        return $this->save($request, new Visit(['patient_id' => $patient->id]), $records);
    }

    public function update(Request $request, Visit $visit, ClinicalRecords $records)
    {
        abort_unless($visit->editableBy($request->user()), 403);

        return $this->save($request, $visit, $records);
    }

    private function form(Request $request, Visit $visit)
    {
        return view('visits.form', [
            'visit' => $visit,
            'departments' => ClinicalRecords::departments($request->user(), $visit)->groupBy('facility.name'),
            'clinicians' => ClinicalRecords::clinicians($request->user(), $visit->provider_id),
            'diagnoses' => Diagnosis::with('icd10')->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $visit->diagnoses()->select('diagnosis_id')))->get()->sortBy('label')->pluck('label', 'id'),
        ]);
    }

    private function save(Request $request, Visit $visit, ClinicalRecords $records)
    {
        $records->enterVisit($visit, $request->all(), $request->user());

        return redirect()->route('visits.show', $visit)->with('success', __('ui.visit_saved', ['no' => $visit->visit_no]));
    }

    public function prescriptionForm(Request $request, Visit $visit, ?Prescription $prescription = null)
    {
        $this->authorizeLine($request, $visit, $prescription);

        return view('visits.prescription', [
            'visit' => $visit,
            'prescription' => $prescription ?? new Prescription(['prescribed_on' => $visit->visit_date, 'clinician_id' => $visit->provider_id, 'clinician_name' => $visit->provider_name]),
            'clinicians' => ClinicalRecords::clinicians($request->user(), $prescription->clinician_id ?? $visit->provider_id),
            'medications' => Medication::where('is_active', true)->when($prescription, fn ($q) => $q->orWhereIn('id', $prescription->items()->select('medication_id')))->get()->sortBy('label')->pluck('label', 'id'),
        ]);
    }

    public function prescriptionSave(Request $request, Visit $visit, ClinicalRecords $records, ?Prescription $prescription = null)
    {
        $this->authorizeLine($request, $visit, $prescription);
        $request->merge(['items' => ClinicalRecords::rows($request->input('items'))]);
        $data = $request->validate([
            'prescribed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...($visit->visit_date ? ['after_or_equal:'.$visit->visit_date->toDateString()] : [])],
            'clinician_id' => ['nullable', 'required_without:clinician_name', Rule::in(ClinicalRecords::clinicians($request->user(), $prescription->clinician_id ?? $visit->provider_id)->keys())],
            'clinician_name' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'reason' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'max:30'],
            'items.*' => ['array'],
            'items.*.medication_id' => ['required', Rule::exists('medications', 'id')],
            'items.*.dosage' => ['required', 'string', 'max:60'],
            'items.*.frequency' => ['required', 'string', 'max:60'],
            'items.*.route' => ['required', Rule::in(config('fieldcare.routes'))],
            'items.*.duration' => ['required', 'string', 'max:40'],
            'items.*.quantity' => ['nullable', 'integer', 'between:1,10000'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);
        $prescription ??= new Prescription(['visit_id' => $visit->id]);
        $prescription->fill(['prescribed_on' => $data['prescribed_on'], 'notes' => $data['notes'] ?? null] + ClinicalRecords::clinician($data, 'clinician'));
        $prescription->auditReason = $data['reason'] ?? null;
        $records->prescription($prescription, array_values($data['items']));

        return redirect()->route('visits.show', $visit)->with('success', __('ui.saved'));
    }

    public function prescriptionArchive(Request $request, Visit $visit, Prescription $prescription)
    {
        $this->authorizeLine($request, $visit, $prescription);
        $prescription->delete();

        return redirect()->route('visits.show', $visit)->with('success', __('ui.prescription_archived', ['no' => $prescription->prescription_no]));
    }

    private function authorizeLine(Request $request, Visit $visit, ?Prescription $prescription): void
    {
        abort_unless($visit->editableBy($request->user()), 403);
        abort_if($prescription && $prescription->visit_id !== $visit->id, 404);
    }
}
