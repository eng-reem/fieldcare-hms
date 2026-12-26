<?php

namespace App\Http\Controllers;

use App\Exports\TableExport;
use App\Models\AuditLog;
use App\Models\Facility;
use App\Services\ReportStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Mpdf\Mpdf;

class ReportController extends Controller
{
    public function show(Request $request, string $report = 'patients')
    {
        return view('reports.show', $this->data($request, $report) + ['surveys' => $report === 'meal' && $request->user()->can('surveys.manage') ? DB::table('meal_surveys')->where('is_active', true)->get() : collect()]);
    }

    public function excel(Request $request, string $report)
    {
        $data = $this->data($request, $report);
        AuditLog::record('exported', null, ['new_values' => ['file' => "report-$report.xlsx"]]);
        $about = ['title' => __('ui.about_report'), 'head' => [__('ui.report'), $data['title']], 'rows' => [...$data['about'], ...array_map(fn ($t) => [$t['title'], $t['note']], array_filter($data['tables'], fn ($t) => $t['note']))]];

        return Excel::download(new TableExport([$about, ...$data['tables']]), "fieldcare-$report-".today()->toDateString().'.xlsx');
    }

    public function pdf(Request $request, string $report)
    {
        $data = $this->data($request, $report);
        AuditLog::record('exported', null, ['new_values' => ['file' => "report-$report.pdf"]]);
        File::ensureDirectoryExists($temp = storage_path('framework/cache/pdf'));
        $pdf = new Mpdf(['tempDir' => $temp, 'format' => 'A4', 'autoScriptToLang' => true, 'autoLangToFont' => true, 'default_font' => 'dejavusans', 'margin_top' => 14, 'margin_bottom' => 18]);
        $pdf->SetDirectionality(app()->getLocale() === 'ar' ? 'rtl' : 'ltr');
        $pdf->SetTitle($data['title']);
        $pdf->WriteHTML(view('reports.pdf', $data)->render());

        return response($pdf->OutputBinaryData(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"fieldcare-$report-".today()->toDateString().'.pdf"']);
    }

    private function data(Request $request, string $report): array
    {
        [$filters, $facilities, $validator] = $this->statFilters($request, ['from', 'to', 'facility', 'department']);
        $group = in_array($request->query('group'), ['day', 'week', 'month'], true) ? $request->query('group') : 'month';
        $departments = $this->departmentNames($request);

        return [
            'report' => $report, 'title' => __("ui.report_types.$report"), 'filters' => $filters, 'group' => $group, 'departments' => $departments,
            'facilities' => $request->user()->facilityLimit() === null ? $facilities->pluck('name', 'id') : null,
            'tables' => (new ReportStats($filters, $request->user()))->tables($report, $group),
            'errorText' => $validator->errors()->first(),
            'about' => [
                [__('ui.period'), ($filters['from'] ?? '…').' – '.($filters['to'] ?? '…')],
                [__('ui.facility'), $request->user()->facilityLimit() === null && ! $filters['facility'] ? __('ui.all_facilities') : $facilities->find($filters['facility'] ?? $request->user()->facilityLimit())?->name],
                [__('ui.department'), $filters['department'] ? $departments[$filters['department']] ?? $filters['department'] : __('ui.all')],
                [__('ui.prepared'), now()->format('Y-m-d H:i')],
            ],
        ];
    }

    public function surveyForm(Request $request, int $survey)
    {
        return view('reports.survey', ['survey' => $s = $this->survey($survey), 'questions' => json_decode($s->questions, true), 'facilities' => $this->surveyFacilities($request)]);
    }

    public function surveySave(Request $request, int $survey)
    {
        $questions = collect(json_decode($this->survey($survey)->questions, true));
        $data = $request->validate([
            'facility_id' => ['required', Rule::in($this->surveyFacilities($request)->keys())],
            'responded_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'gender' => ['nullable', Rule::in(config('fieldcare.genders'))],
            'age_group' => ['nullable', Rule::in(array_keys(config('fieldcare.age_groups')))],
            'answers' => ['required', 'array'],
        ] + $questions->mapWithKeys(fn ($q) => ["answers.{$q['code']}" => ['required', Rule::in(array_column($q['options'], 'value'))]])->all(), [], $questions->mapWithKeys(fn ($q) => ["answers.{$q['code']}" => $q[app()->getLocale()]])->all());
        $data['answers'] = json_encode(collect($data['answers'])->only($questions->pluck('code'))->all());
        DB::table('meal_survey_responses')->insert($data + ['meal_survey_id' => $survey, 'created_at' => now(), 'updated_at' => now()]);

        return redirect()->route('reports.survey', $survey)->with('success', __('ui.response_saved'));
    }

    private function survey(int $id): object
    {
        return DB::table('meal_surveys')->where('is_active', true)->find($id) ?? abort(404);
    }

    private function surveyFacilities(Request $request)
    {
        $limit = $request->user()->facilityLimit();

        return Facility::when($limit !== null, fn ($q) => $q->whereKey($limit))->get()->pluck('name', 'id');
    }
}
