<?php

namespace App\Http\Controllers;

use App\Http\Requests\PatientRequest;
use App\Models\AuditLog;
use App\Models\Facility;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\User;
use App\Services\ClinicalPaper;
use App\Services\PatientRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PatientController extends Controller
{
    private const FILTERS = ['q', 'gender', 'governorate', 'status', 'facility', 'incomplete'];

    public function index(Request $request)
    {
        $f = $this->filters($request, self::FILTERS);

        $user = $request->user();

        return view('patients.index', [
            'f' => $f,
            'patients' => $this->query($f, $user)->paginate(20)->withQueryString(),
            'facilities' => $this->facilities($request),
        ]);
    }

    /** The filtered list, for the screen and for the Excel file. */
    private function query(array $f, User $user)
    {
        return Patient::with('facility')->visibleTo($user)->search($f['q'])
            ->when($f['gender'], fn ($q, $v) => $q->where('gender', $v))
            ->when($f['governorate'], fn ($q, $v) => $q->where('governorate', $v))
            ->when($f['status'], fn ($q, $v) => $q->where('status', $v))
            ->when($f['facility'], fn ($q, $v) => $q->where('facility_id', $v))
            ->when($f['incomplete'], fn ($q) => $q->incomplete())
            ->latest('registration_date')->latest('id');
    }

    public function export(Request $request)
    {
        $f = $this->filters($request, self::FILTERS);
        $code = fn (string $list, ?string $v) => $v === null ? null : __("ui.$list.$v");

        return $this->download('patients', ['patient_no', 'mrn', 'name_ar', 'name_en', 'national_id', 'date_of_birth', 'age', 'gender', 'nationality', 'marital_status', 'governorate', 'city', 'area', 'address', 'phone', 'household_size', 'children_count', 'registration_date', 'facility_id', 'status'], $f,
            $this->query($f, $request->user()), fn (Patient $p) => [$p->patient_no, $p->mrn, $p->name_ar, $p->name_en, $p->national_id, $p->date_of_birth?->toDateString(), $p->age, $code('genders', $p->gender), $code('nationalities', $p->nationality), $code('marital_statuses', $p->marital_status),
                $code('governorates', $p->governorate), $p->city, $p->area, $p->address, $p->phone, $p->household_size, $p->children_count, $p->registration_date->toDateString(), $p->facility->name, $code('patient_statuses', $p->status)]);
    }

    public function create(Request $request)
    {
        abort_if($request->user()->facilityLimit() === 0, 403);

        return view('patients.form', ['patient' => new Patient(['registration_date' => today(), 'facility_id' => $request->user()->facility_id, 'nationality' => 'palestinian']), 'facilities' => $this->facilities($request)]);
    }

    public function store(PatientRequest $request, PatientRegistry $registry)
    {
        return $this->save($request, $registry, new Patient(['facility_id' => $request->user()->facilityLimit(), 'status' => 'active']), 'ui.patient_registered');
    }

    public function show(Request $request, Patient $patient)
    {
        $user = $request->user();
        $patient->load('facility', 'medicalHistories', 'referrals.fromFacility', 'referrals.toFacility', 'followUps.visit.facility', 'followUps.completedVisit');

        return view('patients.show', [
            'patient' => $patient,
            // The whole organisation's record of this patient; visits without a date come first.
            'visits' => $user->can('visits.view') ? $patient->visits()
                ->with(['facility', 'department', 'diagnoses.diagnosis.icd10', 'vitalSigns', 'prescriptions.items.medication', 'laboratoryResults' => fn ($q) => $q->visibleTo($user)->with('test')])
                ->orderByRaw('visit_date is not null')->latest('visit_date')->latest('visit_time')->get() : collect(),
            'history' => $user->canAny(['patients.manage', 'audit.view'])
                ? AuditLog::with('user')->where(fn ($q) => $q->where(fn ($q) => $q->where('record_type', 'Patient')->where('record_id', $patient->id))
                    ->orWhere(fn ($q) => $q->where('record_type', 'MedicalHistory')->whereIn('record_id', $patient->medicalHistories()->withTrashed()->select('id'))))
                    ->latest('id')->limit(100)->get() : null,
        ]);
    }

    /** A printed summary for the patient or the next clinician. */
    public function summary(Patient $patient, ClinicalPaper $paper)
    {
        AuditLog::record('printed', $patient);

        return $this->paper($paper->summary($patient), $patient->patient_no);
    }

    public function openForm(Request $request)
    {
        return view('patients.open', ['patientNo' => $this->filters($request, ['patient_no'])['patient_no']]);
    }

    /** Opens a patient of another facility for staff who hold the Patient ID and a second identifier. */
    public function open(Request $request)
    {
        $user = $request->user();
        abort_if($user->facilityLimit() === 0 || ! $user->canAny(['patients.manage', 'visits.manage']), 403);
        $data = $request->validate([
            'patient_no' => ['required', 'string', 'max:30'],
            'national_id' => ['nullable', 'required_without:date_of_birth', 'digits:9'],
            'date_of_birth' => ['nullable', 'required_without:national_id', 'date_format:Y-m-d'],
        ]);
        $key = "open-patient:$user->id";
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['patient_no' => __('ui.open_throttle', ['n' => (int) ceil(RateLimiter::availableIn($key) / 60)])]);
        }
        $patient = Patient::firstWhere('patient_no', strtoupper($data['patient_no']));
        $matches = $patient
            && (empty($data['national_id']) || $patient->national_id === $data['national_id'])
            && (empty($data['date_of_birth']) || $patient->date_of_birth?->toDateString() === $data['date_of_birth']);
        if (! $matches) {
            RateLimiter::hit($key, 600);
            AuditLog::record('open_failed', $patient);
            throw ValidationException::withMessages(['patient_no' => __('ui.open_no_match')]);
        }
        RateLimiter::clear($key);
        if (! Patient::visibleTo($user)->whereKey($patient->id)->exists()) {
            $request->session()->push('opened_patients', $patient->id);
            AuditLog::record('opened', $patient);
        }

        return redirect()->route('patients.show', $patient);
    }

    public function historyForm(Patient $patient, ?MedicalHistory $history = null)
    {
        return view('patients.history', ['patient' => $patient, 'item' => $history ?? new MedicalHistory(['is_current' => true])]);
    }

    public function historySave(Request $request, Patient $patient, ?MedicalHistory $history = null)
    {
        $data = $request->validate([
            'history_type' => ['required', Rule::in(config('fieldcare.history_types'))],
            'description' => ['required', 'string', 'max:2000'],
            'onset_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'is_current' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $item = $history ?? new MedicalHistory(['patient_id' => $patient->id, 'created_by' => $request->user()->id]);
        $item->auditReason = $data['reason'] ?? null;
        $item->fill(['type' => $data['history_type'], 'updated_by' => $request->user()->id] + collect($data)->only('description', 'onset_date', 'is_current')->all())->save();

        return redirect()->route('patients.show', $patient)->with('success', __('ui.saved'));
    }

    public function edit(Request $request, Patient $patient)
    {
        return view('patients.form', ['patient' => $patient, 'facilities' => $this->facilities($request)]);
    }

    public function update(PatientRequest $request, Patient $patient, PatientRegistry $registry)
    {
        return $this->save($request, $registry, $patient, 'ui.patient_updated');
    }

    private function save(PatientRequest $request, PatientRegistry $registry, Patient $patient, string $message)
    {
        $patient->fill($request->safe()->except('reason'));
        $patient->auditReason = $request->validated('reason');
        $similar = $registry->save($patient, $request->boolean('confirmed'));
        if ($similar->isEmpty()) {
            return redirect()->route('patients.show', $patient)->with('success', __($message, ['no' => $patient->patient_no]));
        }

        // Patients of other facilities are named by number only.
        $visible = Patient::visibleTo($request->user())->whereKey($similar->modelKeys())->pluck('id');

        return back()->withInput()->with('similar', $similar->map(fn (Patient $p) => [
            'no' => $p->patient_no, 'facility' => $p->facility->name,
            'name' => $visible->contains($p->id) ? $p->name : null,
            'born' => $visible->contains($p->id) ? $p->date_of_birth?->toDateString() : null,
            'url' => $visible->contains($p->id) ? route('patients.show', $p) : null,
        ])->all());
    }

    private function facilities(Request $request)
    {
        return $request->user()->facilityLimit() === null ? Facility::where('is_active', true)->get() : null;
    }
}
