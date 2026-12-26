<?php

namespace App\Http\Controllers;

use App\Models\Facility;
use App\Models\LaboratoryResult;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Services\ClinicalRecords;
use Illuminate\Http\Request;

class LaboratoryController extends Controller
{
    private const FILTERS = ['q', 'from', 'to', 'facility', 'test', 'status'];

    public function index(Request $request)
    {
        $user = $request->user();
        $f = $this->filters($request, self::FILTERS);

        return view('laboratory.index', [
            'f' => $f,
            'results' => $this->query($f, $user)->paginate(20)->withQueryString(),
            'tests' => ClinicalRecords::tests($request->user())->pluck('name', 'id'),
            'facilities' => $user->facilityLimit() === null ? Facility::all() : null,
        ]);
    }

    /** The filtered list, for the screen and for the Excel file. */
    private function query(array $f, User $user)
    {
        return LaboratoryResult::with('visit.patient', 'visit.facility', 'test')->visibleTo($user)
            ->whereHas('visit', fn ($q) => $q->visibleTo($user)->when($f['facility'], fn ($q, $v) => $q->where('facility_id', $v))
                ->when($f['q'], fn ($q, $v) => $q->where(fn ($q) => $q->where('visit_no', strtoupper($v))->orWhereIn('patient_id', Patient::search($v)->select('id')))))
            ->when($f['from'], fn ($q, $v) => $q->where('collected_on', '>=', $v))->when($f['to'], fn ($q, $v) => $q->where('collected_on', '<=', $v))
            ->when($f['test'], fn ($q, $v) => $q->where('laboratory_test_id', $v))->when($f['status'], fn ($q, $v) => $q->where('status', $v))
            ->latest('collected_on')->latest('id');
    }

    public function export(Request $request)
    {
        $f = $this->filters($request, self::FILTERS);

        return $this->download('laboratory', ['patient_no', 'mrn', 'name', 'visit_no', 'laboratory_test_id', 'category', 'collected_on', 'result_on', 'result', 'unit', 'reference_range', 'lab_status', 'facility_id', 'notes'], $f,
            $this->query($f, $request->user()), fn (LaboratoryResult $r) => [$r->visit->patient->patient_no, $r->visit->patient->mrn, $r->visit->patient->name, $r->visit->visit_no, $r->test->name, __("ui.lab_categories.{$r->test->category}"), $r->collected_on?->toDateString(), $r->result_on?->toDateString(),
                $r->result, $r->unit, $r->reference_range, __("ui.lab_status.$r->status"), $r->visit->facility->name, $r->notes]);
    }

    public function form(Request $request, Visit $visit, ?LaboratoryResult $result = null)
    {
        $this->check($request, $visit, $result);

        return view('laboratory.form', [
            'visit' => $visit,
            'result' => $result ?? new LaboratoryResult(['status' => 'pending', 'facility_id' => $visit->facility_id, 'collected_on' => $visit->visit_date]),
            'tests' => ClinicalRecords::tests($request->user())->pluck('name', 'id'),
            'facilities' => Facility::where('is_active', true)->get()->pluck('name', 'id'),
        ]);
    }

    public function save(Request $request, Visit $visit, ClinicalRecords $records, ?LaboratoryResult $result = null)
    {
        $this->check($request, $visit, $result);
        $records->enterResult($visit, $result, $request->all(), $request->user());

        return redirect()->route('visits.show', $visit)->with('success', __('ui.saved'));
    }

    private function check(Request $request, Visit $visit, ?LaboratoryResult $result): void
    {
        abort_unless($visit->editableBy($request->user()), 403);
        abort_if($result && $result->visit_id !== $visit->id, 404);
    }
}
