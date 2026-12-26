<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Facility;
use App\Models\FollowUp;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\Visit;
use App\Services\ClinicalPaper;
use App\Services\ClinicalRecords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ReferralController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $f = $this->filters($request, ['q', 'from', 'to', 'direction', 'facility', 'status']);
        $limit = $user->facilityLimit();

        return view('referrals.index', [
            'list' => 'referrals', 'f' => $f,
            'rows' => Referral::with('patient', 'visit', 'fromFacility', 'toFacility')->visibleTo($user)
                ->when($f['q'], fn ($q, $v) => $q->where(fn ($q) => $q->where('referral_no', strtoupper($v))->orWhereIn('patient_id', Patient::search($v)->select('id'))))
                ->when($f['from'], fn ($q, $v) => $q->where('referred_on', '>=', $v))->when($f['to'], fn ($q, $v) => $q->where('referred_on', '<=', $v))
                ->when($limit !== null && $f['direction'], fn ($q) => $q->where($f['direction'] === 'incoming' ? 'to_facility_id' : 'from_facility_id', $limit))
                ->when($f['facility'], fn ($q, $v) => $q->where(fn ($q) => $q->where('from_facility_id', $v)->orWhere('to_facility_id', $v)))
                ->when($f['status'], fn ($q, $v) => $q->where('status', $v))->latest('referred_on')->latest('id')->paginate(20)->withQueryString(),
            'facilities' => $limit === null ? Facility::all()->pluck('name', 'id') : null,
        ]);
    }

    public function followUps(Request $request)
    {
        $user = $request->user();
        $f = $this->filters($request, ['q', 'from', 'to', 'facility', 'status']);
        $today = today()->toDateString();

        return view('referrals.index', [
            'list' => 'follow-ups', 'f' => $f,
            'rows' => FollowUp::with('patient', 'visit.facility', 'visit.department', 'completedVisit')->visibleTo($user)
                ->when($f['q'], fn ($q, $v) => $q->whereIn('patient_id', Patient::search($v)->select('id')))
                ->when($f['from'], fn ($q, $v) => $q->where('due_on', '>=', $v))->when($f['to'], fn ($q, $v) => $q->where('due_on', '<=', $v))
                ->when($f['facility'], fn ($q, $v) => $q->whereHas('visit', fn ($q) => $q->where('facility_id', $v)))
                ->when($f['status'], fn ($q, $v) => $v === 'overdue' ? $q->where('status', 'scheduled')->where('due_on', '<', $today) : $q->where('status', $v))
                // Appointments still to come first, the nearest at the top.
                ->orderByRaw("status = 'scheduled' desc")->orderByRaw("case when status = 'scheduled' then due_on end")->latest('due_on')->paginate(20)->withQueryString(),
            'facilities' => $user->facilityLimit() === null ? Facility::all()->pluck('name', 'id') : null,
        ]);
    }

    public function show(Request $request, Referral $referral)
    {
        return view('referrals.show', [
            'referral' => $referral->load('patient', 'visit', 'fromFacility', 'toFacility', 'fromDepartment', 'toDepartment'),
            'next' => $referral->nextStatuses($request->user()),
            'history' => AuditLog::with('user')->where('record_type', 'Referral')->where('record_id', $referral->id)->latest('id')->get(),
        ]);
    }

    /** The letter that goes with the patient to the receiving facility. */
    public function letter(Referral $referral, ClinicalPaper $paper)
    {
        AuditLog::record('printed', $referral);

        return $this->paper($paper->letter($referral), $referral->referral_no);
    }

    public function create(Request $request, Visit $visit)
    {
        abort_unless($visit->editableBy($request->user()), 403);

        return $this->form(new Referral(['referred_on' => $visit->visit_date, 'visit_id' => $visit->id, 'patient_id' => $visit->patient_id]));
    }

    public function edit(Request $request, Referral $referral)
    {
        abort_unless($referral->editableBy($request->user()), 403);

        return $this->form($referral);
    }

    public function store(Request $request, Visit $visit, ClinicalRecords $records)
    {
        abort_unless($visit->editableBy($request->user()), 403);

        return $this->save($request, new Referral(['patient_id' => $visit->patient_id, 'visit_id' => $visit->id, 'from_facility_id' => $visit->facility_id, 'from_department_id' => $visit->department_id, 'status' => 'pending']), $records);
    }

    public function update(Request $request, Referral $referral, ClinicalRecords $records)
    {
        abort_unless($referral->editableBy($request->user()), 403);

        return $this->save($request, $referral, $records);
    }

    private function form(Referral $referral)
    {
        return view('referrals.form', [
            'referral' => $referral,
            'facilities' => Facility::where('is_active', true)->get()->pluck('name', 'id'),
            'departments' => Department::with('facility')->where('is_active', true)->orderBy('facility_id')->orderBy('id')->get()->groupBy('facility.name')->map(fn ($d) => $d->pluck('name', 'id')),
        ]);
    }

    private function save(Request $request, Referral $referral, ClinicalRecords $records)
    {
        $from = $referral->visit->visit_date?->toDateString();
        $validator = Validator::make($request->all(), [
            'referred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...($from ? ["after_or_equal:$from"] : [])],
            'to_facility_id' => ['required', Rule::exists('facilities', 'id')->where('is_active', true)],
            'to_department_id' => ['nullable', Rule::exists('departments', 'id')->where('facility_id', $request->input('to_facility_id'))],
            'referral_reason' => ['required', 'string', 'max:2000'],
            'follow_up_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:referred_on'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $validator->after(function ($v) use ($request, $referral) {
            // Inside one facility the referral must go to another department.
            if ((int) $request->input('to_facility_id') === $referral->from_facility_id && in_array((int) $request->input('to_department_id'), [0, $referral->from_department_id], true)) {
                $v->errors()->add('to_department_id', __('ui.referral_same_place'));
            }
        });
        $data = $validator->validate();
        $referral->auditReason = $data['reason'] ?? null;
        $referral->fill(['reason' => $data['referral_reason'], 'to_department_id' => $data['to_department_id'] ?? null, 'follow_up_date' => $data['follow_up_date'] ?? null, 'notes' => $data['notes'] ?? null]
            + collect($data)->only('referred_on', 'to_facility_id')->all());
        $records->referral($referral);

        return redirect()->route('referrals.show', $referral)->with('success', __('ui.saved'));
    }

    public function status(Request $request, Referral $referral)
    {
        $next = $referral->nextStatuses($request->user());
        abort_if(! $next, 403);
        $data = $request->validate([
            'referral_status' => ['required', Rule::in($next)],
            'outcome' => ['nullable', 'required_if:referral_status,completed', 'string', 'max:2000'],
            'status_note' => ['nullable', 'required_if:referral_status,cancelled', 'string', 'max:500'],
        ], ['referral_status.in' => __('ui.referral_changed'), 'outcome.required_if' => __('ui.outcome_needed'), 'status_note.required_if' => __('ui.cancel_reason_needed')]);
        $referral->auditReason = $data['status_note'] ?? null;
        $referral->update(['status' => $data['referral_status'], 'outcome' => $data['outcome'] ?? $referral->outcome, 'updated_by' => $request->user()->id]);

        return redirect()->route('referrals.show', $referral)->with('success', __('ui.saved'));
    }

    public function followUpForm(FollowUp $followUp)
    {
        return view('referrals.follow-up', ['item' => $followUp->load('patient', 'visit.facility'), 'visits' => $this->laterVisits($followUp)->mapWithKeys(fn ($v) => [$v->id => "$v->visit_no · ".$v->visit_date->format('Y-m-d').' · '.$v->facility->name])]);
    }

    public function followUpSave(Request $request, FollowUp $followUp)
    {
        $data = $request->validate([
            'follow_up_status' => ['required', Rule::in(config('fieldcare.follow_up_status'))],
            'completed_visit_id' => ['nullable', 'required_if:follow_up_status,attended', 'prohibited_unless:follow_up_status,attended', Rule::in($this->laterVisits($followUp)->modelKeys())],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['completed_visit_id.required_if' => __('ui.attended_needs_visit'), 'completed_visit_id.prohibited_unless' => __('ui.visit_only_attended')]);
        if ($data['follow_up_status'] === 'missed' && $followUp->due_on->gte(today())) {
            return back()->withInput()->withErrors(['follow_up_status' => __('ui.not_due_yet')]);
        }
        $followUp->update(['status' => $data['follow_up_status'], 'completed_visit_id' => $data['completed_visit_id'] ?? null, 'notes' => $data['notes'] ?? null, 'updated_by' => $request->user()->id]);

        return redirect()->route('referrals.follow-ups')->with('success', __('ui.saved'));
    }

    /** Visits that can count as attending the appointment: later ones that were not cancelled. */
    private function laterVisits(FollowUp $followUp)
    {
        return Visit::with('facility')->where('patient_id', $followUp->patient_id)->whereKeyNot($followUp->visit_id)->where('status', '!=', 'cancelled')
            ->when($followUp->visit->visit_date, fn ($q, $d) => $q->where('visit_date', '>=', $d->toDateString()))->whereNotNull('visit_date')->orderBy('visit_date')->get();
    }
}
