<?php

namespace App\Http\Controllers;

use App\Models\Diagnosis;
use App\Models\Icd10Code;
use App\Models\Medication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReferenceController extends Controller
{
    public function diagnoses(Request $request)
    {
        $f = $this->filters($request, ['q', 'category', 'active']);
        $like = '%'.addcslashes((string) $f['q'], '%_\\').'%';

        return view('reference.index', [
            'list' => 'diagnoses', 'f' => $f,
            'rows' => Diagnosis::with('icd10')->withCount('visitDiagnoses')
                ->when($f['q'], fn ($q) => $q->where(fn ($q) => $q->where('name_en', 'like', $like)->orWhere('name_ar', 'like', $like)->orWhereHas('icd10', fn ($c) => $c->where('code', 'like', $like))))
                ->when($f['category'], fn ($q, $v) => $q->where('category', $v))->when($f['active'] !== null, fn ($q) => $q->where('is_active', $f['active'] === '1'))
                ->orderBy('name_en')->paginate(20)->withQueryString(),
        ]);
    }

    public function medications(Request $request)
    {
        $f = $this->filters($request, ['q', 'active']);
        $like = '%'.addcslashes((string) $f['q'], '%_\\').'%';

        return view('reference.index', [
            'list' => 'medications', 'f' => $f,
            'rows' => Medication::when($f['q'], fn ($q) => $q->where(fn ($q) => $q->where('name_en', 'like', $like)->orWhere('name_ar', 'like', $like)->orWhere('code', 'like', $like)))
                ->when($f['active'] !== null, fn ($q) => $q->where('is_active', $f['active'] === '1'))->orderBy('name_en')->paginate(20)->withQueryString(),
        ]);
    }

    public function diagnosisForm(?Diagnosis $diagnosis = null)
    {
        return view('reference.form', ['list' => 'diagnoses', 'item' => $diagnosis ?? new Diagnosis(['is_active' => true])]);
    }

    public function medicationForm(?Medication $medication = null)
    {
        return view('reference.form', ['list' => 'medications', 'item' => $medication ?? new Medication(['is_active' => true])]);
    }

    public function diagnosisSave(Request $request, ?Diagnosis $diagnosis = null)
    {
        $request->merge(['icd_code' => is_string($request->input('icd_code')) ? strtoupper(trim($request->input('icd_code'))) : null]);
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:200', Rule::unique('diagnoses')->ignore($diagnosis)->withoutTrashed()],
            'name_ar' => ['nullable', 'string', 'max:200'],
            'category' => ['required', Rule::in(config('fieldcare.diagnosis_categories'))],
            'icd_code' => ['required', 'regex:/^[A-Z]\d{2}(\.\d{1,2})?$/'],
            'icd_title' => ['nullable', 'string', 'max:200'],
            'is_active' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], ['icd_code.regex' => __('ui.icd_format')]);
        $code = Icd10Code::firstWhere('code', $data['icd_code']);
        if (! $code && empty($data['icd_title'])) {
            throw ValidationException::withMessages(['icd_title' => __('ui.icd_title_needed')]);
        }
        if ($diagnosis?->icd10 && $diagnosis->icd10->code !== $data['icd_code'] && $diagnosis->visitDiagnoses()->exists()) {
            throw ValidationException::withMessages(['icd_code' => __('ui.icd_in_use')]);
        }
        DB::transaction(function () use ($data, $code, &$diagnosis) {
            $code ??= Icd10Code::create(['code' => $data['icd_code'], 'title_en' => $data['icd_title'], 'chapter' => Icd10Code::chapterOf($data['icd_code'])]);
            $diagnosis ??= new Diagnosis;
            $diagnosis->auditReason = $data['reason'] ?? null;
            $diagnosis->fill(['name_en' => $data['name_en'], 'name_ar' => $data['name_ar'] ?? null, 'category' => $data['category'], 'is_active' => (bool) $data['is_active'], 'icd10_code_id' => $code->id])->save();
        });

        return redirect()->route('diagnoses')->with('success', __('ui.saved'));
    }

    public function medicationSave(Request $request, ?Medication $medication = null)
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:150', Rule::unique('medications')->ignore($medication)->where('strength', $request->input('strength'))->where('form', $request->input('form'))],
            'name_ar' => ['nullable', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:30', Rule::unique('medications')->ignore($medication)],
            'form' => ['nullable', 'string', 'max:40'],
            'strength' => ['nullable', 'string', 'max:40'],
            'is_active' => ['required', 'boolean'],
        ]);
        ($medication ?? new Medication)->fill(['is_active' => (bool) $data['is_active']] + $data)->save();

        return redirect()->route('medications')->with('success', __('ui.saved'));
    }
}
