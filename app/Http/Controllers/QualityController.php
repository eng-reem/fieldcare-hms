<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DataQualityIssue;
use App\Models\Facility;
use App\Models\Patient;
use App\Models\User;
use App\Services\QualityChecks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class QualityController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $f = $this->filters($request, ['q', 'category', 'rule', 'status', 'assigned', 'facility']);
        $limit = $user->facilityLimit();
        $base = DataQualityIssue::atFacility($limit ?? ($f['facility'] ? (int) $f['facility'] : null));

        return view('quality.index', [
            'f' => $f,
            'counts' => (clone $base)->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status'),
            'issues' => $base->with('patient', 'assignee')
                ->when($f['q'], fn ($q, $v) => $q->where(fn ($q) => $q->where('issue_no', strtoupper($v))->orWhereIn('patient_id', Patient::withTrashed()->search($v)->select('id'))))
                ->when($f['category'], fn ($q, $v) => $q->where('category', $v))->when($f['rule'], fn ($q, $v) => $q->where('rule_code', $v))
                ->when($f['status'], fn ($q, $v) => $v === 'waiting' ? $q->whereIn('status', DataQualityIssue::WAITING) : $q->where('status', $v))
                ->when($f['assigned'], fn ($q, $v) => $v === 'me' ? $q->where('assigned_to', $user->id) : $q->whereNull('assigned_to'))
                ->latest('detected_at')->latest('id')->paginate(20)->withQueryString(),
            'facilities' => $limit === null ? Facility::all()->pluck('name', 'id') : null,
        ]);
    }

    public function run(QualityChecks $checks)
    {
        $found = $checks->run();

        return redirect()->route('quality')->with('success', __('ui.checks_done', $found));
    }

    public function show(Request $request, DataQualityIssue $issue, QualityChecks $checks)
    {
        return view('quality.show', [
            'issue' => $issue->load('patient', 'assignee', 'resolver'),
            'record' => $issue->record(),
            'found' => $checks->stillFound($issue),
            'statuses' => $this->statuses($request, $issue),
            'staff' => $this->staff($issue),
            'history' => AuditLog::with('user')->where('record_type', 'DataQualityIssue')->where('record_id', $issue->id)->latest('id')->get(),
        ]);
    }

    public function update(Request $request, DataQualityIssue $issue, QualityChecks $checks)
    {
        $statuses = $this->statuses($request, $issue);
        abort_if(! $statuses, 403);
        $manager = $request->user()->can('quality.manage');
        $validator = Validator::make($request->all(), [
            'issue_status' => ['required', Rule::in($statuses)],
            'assigned_to' => $manager ? ['nullable', 'required_if:issue_status,under_review', Rule::in($this->staff($issue)->keys())] : ['exclude'],
            'resolution_notes' => ['nullable', 'required_if:issue_status,resolved,cannot_be_verified', 'string', 'max:2000'],
            'source_document' => ['nullable', 'required_if:issue_status,resolved', 'string', 'max:255'],
        ], ['resolution_notes.required_if' => __('ui.notes_needed'), 'source_document.required_if' => __('ui.source_needed'), 'assigned_to.required_if' => __('ui.assignee_needed')]);
        $validator->after(function ($v) use ($request, $issue, $checks) {
            if ($request->input('issue_status') === 'resolved' && $issue->status !== 'resolved' && ! in_array($issue->rule_code, QualityChecks::JUDGEMENT, true) && $checks->stillFound($issue)) {
                $v->errors()->add('issue_status', __('ui.still_found'));
            }
        });
        $data = $validator->validate();
        $closed = $data['issue_status'] === 'resolved';
        $issue->update(['status' => $data['issue_status'], 'resolution_notes' => $data['resolution_notes'] ?? null, 'source_document' => $data['source_document'] ?? null,
            'resolved_by' => $closed ? ($issue->resolved_by ?? $request->user()->id) : null, 'resolved_at' => $closed ? ($issue->resolved_at ?? now()) : null]
            + ($manager ? ['assigned_to' => $data['assigned_to'] ?? null] : []));

        return redirect()->route('quality.show', $issue)->with('success', __('ui.saved'));
    }

    /** Officers assign and close issues. Operators record their findings on issues assigned to them. */
    private function statuses(Request $request, DataQualityIssue $issue): array
    {
        $user = $request->user();

        return match (true) {
            $user->can('quality.manage') => $issue->status === 'open' ? config('fieldcare.issue_status') : ['under_review', 'resolved', 'cannot_be_verified'],
            $user->can('quality.work') && $issue->assigned_to === $user->id && $issue->status === 'under_review' => ['under_review'],
            default => [],
        };
    }

    /** People of the same facility, and organisation-wide staff, who may work on issues. */
    private function staff(DataQualityIssue $issue)
    {
        $record = $issue->record();
        $facility = match ($issue->record_type) {
            'laboratory_result' => $record?->visit?->facility_id, 'referral' => $record?->from_facility_id, default => $record?->facility_id,
        };

        return User::permission('quality.work')->where('is_active', true)->orderBy('name')->get()->filter(fn ($u) => in_array($u->facilityLimit(), [null, $facility], true))->pluck('name', 'id');
    }
}
