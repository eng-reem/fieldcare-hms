<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Services\PatientMerge;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PatientMergeController extends Controller
{
    /** The address names the record that is kept; "with" is the duplicate. */
    public function form(Request $request, Patient $patient)
    {
        $number = $this->filters($request, ['with'])['with'];
        $other = $number ? $this->other($request, $patient, $number) : null;

        return view('patients.merge', ['patient' => $patient->load('facility'), 'other' => $other, 'number' => $number,
            'counts' => $other ? [PatientMerge::counts($patient), PatientMerge::counts($other)] : null]);
    }

    public function store(Request $request, Patient $patient, PatientMerge $merge)
    {
        $data = $request->validate([
            'with' => ['required', 'string', 'max:30'],
            'take' => ['array'],
            'take.*' => [Rule::in(['keep', 'duplicate'])],
            'source_document' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:500'],
            'same_person' => ['accepted'],
        ]);
        $other = $this->other($request, $patient, $data['with']) ?? throw ValidationException::withMessages(['with' => __('ui.merge_not_found')]);
        $merge->merge($patient, $other, array_keys($data['take'] ?? [], 'duplicate', true), $data['source_document'], $data['reason']);

        return redirect()->route('patients.show', $patient)->with('success', __('ui.merged', ['old' => $other->patient_no, 'no' => $patient->patient_no]));
    }

    private function other(Request $request, Patient $patient, string $number): ?Patient
    {
        return Patient::visibleTo($request->user())->with('facility')->where('patient_no', strtoupper($number))->whereKeyNot($patient->id)->first();
    }
}
