<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Facility;
use App\Models\LaboratoryTest;
use App\Models\User;
use App\Services\Backup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Facilities with their departments, and the list of laboratory tests. */
class SettingsController extends Controller
{
    public function index(Backup $backup)
    {
        return view('settings.index', ['facilities' => Facility::with('departments')->orderBy('id')->get(), 'tests' => LaboratoryTest::orderBy('category')->orderBy('name_en')->get(), 'backup' => $backup->latest()]);
    }

    public function facilityForm(?Facility $facility = null)
    {
        return $this->form('facilities', $facility ?? new Facility(['is_active' => true]));
    }

    public function facilitySave(Request $request, ?Facility $facility = null)
    {
        $data = $request->validate($this->names($facility, Rule::unique('facilities')) + [
            'facility_type' => ['required', Rule::in(config('fieldcare.facility_types'))],
            'governorate' => ['required', Rule::in(config('fieldcare.governorates'))],
        ]);
        if ($facility && ! $data['is_active'] && User::where('facility_id', $facility->id)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['is_active' => __('ui.facility_has_users')]);
        }

        return $this->save($facility ?? new Facility, ['type' => $data['facility_type']] + $data);
    }

    public function departmentForm(Facility $facility, ?Department $department = null)
    {
        return $this->form('departments', $department ?? new Department(['is_active' => true, 'facility_id' => $facility->id]), $facility);
    }

    public function departmentSave(Request $request, Facility $facility, ?Department $department = null)
    {
        return $this->save($department ?? new Department(['facility_id' => $facility->id]), $request->validate($this->names($department, Rule::unique('departments')->where('facility_id', $facility->id))));
    }

    public function testForm(?LaboratoryTest $test = null)
    {
        return $this->form('tests', $test ?? new LaboratoryTest(['is_active' => true, 'is_sensitive' => false]));
    }

    public function testSave(Request $request, ?LaboratoryTest $test = null)
    {
        $data = $request->validate($this->names($test, Rule::unique('laboratory_tests')) + [
            'lab_category' => ['required', Rule::in(config('fieldcare.lab_categories'))],
            'result_type' => ['required', Rule::in(['numeric', 'text'])],
            'unit' => ['nullable', 'string', 'max:30'],
            'reference_range' => ['nullable', 'string', 'max:60'],
            'is_sensitive' => ['required', 'boolean'],
        ]);
        if ($test && $test->result_type !== $data['result_type'] && DB::table('laboratory_results')->where('laboratory_test_id', $test->id)->exists()) {
            throw ValidationException::withMessages(['result_type' => __('ui.result_type_in_use')]);
        }

        return $this->save($test ?? new LaboratoryTest, ['category' => $data['lab_category']] + $data);
    }

    /** The code links records, imports and reports, so it is set once and never changed. */
    private function names(?object $item, $unique): array
    {
        return ($item ? [] : ['code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', $unique]]) + [
            'name_en' => ['required', 'string', 'max:150'],
            'name_ar' => ['required', 'string', 'max:150'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    private function form(string $list, object $item, ?Facility $facility = null)
    {
        return view('settings.form', ['list' => $list, 'item' => $item, 'facility' => $facility]);
    }

    private function save(object $item, array $data)
    {
        $item->fill(collect($data)->except('facility_type', 'lab_category')->map(fn ($v, $k) => str_starts_with($k, 'is_') ? (bool) $v : $v)->all())->save();

        return redirect()->route('settings')->with('success', __('ui.saved'));
    }
}
