<?php

namespace App\Http\Controllers;

use App\Exports\TableExport;
use App\Models\AuditLog;
use App\Models\Facility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Mpdf\Mpdf;

abstract class Controller
{
    /** Text filters from the address bar; anything that is not plain text is ignored. */
    protected function filters(Request $request, array $keys): array
    {
        return array_map(fn ($v) => is_string($v) && trim($v) !== '' ? trim($v) : null, $request->only($keys)) + array_fill_keys($keys, null);
    }

    /**
     * Filters shared by the dashboard and the reports. Values that are not valid fall back to the last 90 days.
     *
     * @return array{0: array, 1: Collection, 2: \Illuminate\Contracts\Validation\Validator}
     */
    protected function statFilters(Request $request, array $keys): array
    {
        $all = ['from', 'to', 'facility', 'department', 'gender', 'age_group'];
        $defaults = ['from' => today()->subDays(89)->toDateString(), 'to' => today()->toDateString()] + array_fill_keys($all, null);
        $limit = $request->user()->facilityLimit();
        $facilities = Facility::when($limit !== null, fn ($q) => $q->whereKey($limit))->orderBy('id')->get();

        // An empty date in a submitted form means "no limit"; without a form the last 90 days are shown.
        $input = $request->hasAny($keys) ? $request->only($keys) + array_fill_keys($all, null) : $defaults;
        $validator = Validator::make($input, [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...(empty($input['from']) ? [] : ['after_or_equal:from'])],
            'facility' => ['nullable', Rule::in($facilities->modelKeys())],
            'department' => ['nullable', 'string', Rule::exists('departments', 'code')],
            'gender' => ['nullable', Rule::in(config('fieldcare.genders'))],
            'age_group' => ['nullable', Rule::in(array_keys(config('fieldcare.age_groups')))],
        ]);
        $filters = $validator->fails() ? $defaults : $validator->validated() + $defaults;
        $filters['facility'] = $filters['facility'] ? (int) $filters['facility'] : null;

        return [$filters, $facilities, $validator];
    }

    /** Department names by code. The same department at several facilities has one code. */
    protected function departmentNames(Request $request): Collection
    {
        $limit = $request->user()->facilityLimit();

        return DB::table('departments')->when($limit !== null, fn ($q) => $q->where('facility_id', $limit))->orderBy('id')->pluck('name_'.app()->getLocale(), 'code');
    }

    /** An A4 PDF of titled tables: reports, patient summaries and referral letters. */
    protected function paper(array $data, string $name)
    {
        File::ensureDirectoryExists($temp = storage_path('framework/cache/pdf'));
        $pdf = new Mpdf(['tempDir' => $temp, 'format' => 'A4', 'autoScriptToLang' => true, 'autoLangToFont' => true, 'default_font' => 'dejavusans', 'margin_top' => 14, 'margin_bottom' => 18]);
        $pdf->SetDirectionality(app()->getLocale() === 'ar' ? 'rtl' : 'ltr');
        $pdf->SetTitle($data['title']);
        $pdf->WriteHTML(view('reports.pdf', $data)->render());

        return response($pdf->OutputBinaryData(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"fieldcare-$name-".today()->toDateString().'.pdf"']);
    }

    /** Sends a filtered list with patient identities as an Excel file, and records who took it. */
    protected function download(string $name, array $columns, array $filters, Builder $query, callable $row)
    {
        set_time_limit(180);
        AuditLog::record('exported', null, ['new_values' => ['file' => "$name.xlsx", 'rows' => $query->count()] + array_filter($filters)]);
        $table = ['title' => __("ui.nav.$name"), 'head' => array_map(fn ($c) => __("ui.fields.$c"), $columns), 'rows' => $query->lazy(500)->map($row)];

        return Excel::download(new TableExport([$table]), "fieldcare-$name-".today()->toDateString().'.xlsx');
    }
}
