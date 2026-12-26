<?php

namespace App\Http\Controllers;

use App\Models\Visit;
use App\Models\VitalSign;
use Illuminate\Http\Request;

class VitalSignController extends Controller
{
    public function form(Request $request, Visit $visit, ?VitalSign $vital = null)
    {
        $this->check($request, $visit, $vital);
        $today = ! $visit->visit_date || $visit->visit_date->isToday();

        return view('visits.vitals', ['visit' => $visit, 'vital' => $vital ?? new VitalSign(['measured_at' => $today ? now() : $visit->visit_date->setTimeFromTimeString($visit->visit_time ?? '00:00')])]);
    }

    public function save(Request $request, Visit $visit, ?VitalSign $vital = null)
    {
        $this->check($request, $visit, $vital);
        $rules = [];
        foreach (VitalSign::LIMITS as $field => [$min, $max]) {
            $others = implode(',', array_diff(array_keys(VitalSign::LIMITS), [$field]));
            $rules[$field] = ['nullable', ...($field === 'temperature' ? ["required_without_all:$others"] : []), ...(in_array($field, VitalSign::DECIMALS, true) ? ['decimal:0,1'] : ['integer']), "between:$min,$max"];
        }
        $rules['systolic'][] = 'required_with:diastolic';
        $rules['diastolic'] = [...$rules['diastolic'], 'required_with:systolic', ...($request->filled('systolic') ? ['lt:systolic'] : [])];
        $data = $request->validate($rules + [
            'measured_at' => ['required', 'date_format:Y-m-d\TH:i', 'before_or_equal:now', ...($visit->visit_date ? ['after_or_equal:'.$visit->visit_date->toDateString()] : [])],
            'notes' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], ['temperature.required_without_all' => __('ui.vitals_needed'), 'diastolic.lt' => __('ui.diastolic_lower')]);

        $user = $request->user()->id;
        $vital ??= new VitalSign(['visit_id' => $visit->id, 'created_by' => $user]);
        $vital->auditReason = $data['reason'] ?? null;
        $vital->fill(collect($data)->except('reason', 'measured_at')->all() + ['updated_by' => $user]);
        // The form has no seconds; an unchanged time is not a correction.
        if ($vital->measured_at?->format('Y-m-d\TH:i') !== $data['measured_at']) {
            $vital->measured_at = $data['measured_at'];
        }
        $vital->save();

        return redirect()->route('visits.show', $visit)->with('success', __('ui.saved'));
    }

    public function archive(Request $request, Visit $visit, VitalSign $vital)
    {
        $this->check($request, $visit, $vital);
        $vital->delete();

        return redirect()->route('visits.show', $visit)->with('success', __('ui.vitals_archived'));
    }

    private function check(Request $request, Visit $visit, ?VitalSign $vital): void
    {
        abort_unless($visit->editableBy($request->user()), 403);
        abort_if($vital && $vital->visit_id !== $visit->id, 404);
    }
}
