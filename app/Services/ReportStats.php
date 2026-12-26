<?php

namespace App\Services;

use App\Models\DataQualityIssue;
use App\Models\Facility;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Statistical reports. Every report is a list of tables, so the screen, the PDF and the Excel file show the same figures.
 * Reports contain totals only: no names, numbers or other identifiers of patients.
 * Definitions are the same as on the dashboard; each table explains its own formula (ui.report_notes).
 */
class ReportStats extends DashboardStats
{
    public const TYPES = ['patients', 'activity', 'laboratory', 'quality', 'meal'];

    private const MANDATORY = ['name', 'date_of_birth', 'gender', 'governorate', 'mrn'];

    /** @return list<array{key: string, title: string, head: list<string>, rows: list<list<string|int|float|null>>, chart: ?string, note: ?string}> */
    public function tables(string $type, string $group = 'month'): array
    {
        return match ($type) {
            'patients' => $this->patientReport(),
            'activity' => $this->activityReport($group),
            'laboratory' => $this->laboratoryReport(),
            'quality' => $this->qualityReport(),
            'meal' => $this->mealReport(),
        };
    }

    private function table(string $key, array $head, array $rows, ?string $chart = null, ?string $title = null): array
    {
        $note = "ui.report_notes.$key";

        return ['key' => $key, 'title' => $title ?? __("ui.report_tables.$key"), 'head' => array_map(fn ($h) => __("ui.report_heads.$h"), $head), 'rows' => $rows, 'chart' => $chart, 'note' => trans()->has($note) ? __($note) : null];
    }

    /** [[label, n]] becomes [[label, n, share of all]]. */
    private function shares(array $rows): array
    {
        $total = array_sum(array_column($rows, 1));

        return array_map(fn ($r) => [$r[0], $r[1], $this->percent($r[1], $total)], $rows);
    }

    private function percent(int|float $part, int|float $whole): ?string
    {
        return $whole ? number_format($part / $whole * 100, 1).'%' : null;
    }

    private function indicators(array $values): array
    {
        return array_map(fn ($key, $value) => [__("ui.indicators.$key"), $value], array_keys($values), $values);
    }

    /** @return array{served: int, new: int, returning: int} */
    private function served(): array
    {
        $served = $this->visits()->distinct()->count('v.patient_id');
        $returning = $this->f['from'] ? $this->returning() : 0;

        return ['served' => $served, 'new' => $served - $returning, 'returning' => $returning];
    }

    private function patientReport(): array
    {
        $r = $this->registered();
        $served = $this->served();

        return [
            $this->table('patient_summary', ['indicator', 'value'], $this->indicators(['registered' => (clone $r)->count(), 'served' => $served['served']])),
            $this->table('by_gender', ['gender', 'patients', 'share'], $this->shares($this->byCode($r, 'p.gender', 'genders')), 'bars'),
            $this->table('by_age', ['age_group', 'patients', 'share'], $this->shares($this->byAge($r)), 'bars'),
            $this->table('by_governorate', ['governorate', 'patients', 'share'], $this->shares($this->byCode($r, 'p.governorate', 'governorates')), 'bars'),
            $this->table('new_returning', ['group', 'patients', 'share'], $this->shares([[__('ui.indicators.new'), $served['new']], [__('ui.indicators.returning'), $served['returning']]]), 'bars'),
        ];
    }

    private function activityReport(string $group): array
    {
        $v = $this->visits();
        $name = 'name_'.app()->getLocale();
        $departments = DB::table('departments')->orderBy('id')->pluck($name, 'code');
        $byDepartment = (clone $v)->join('departments as d', 'd.id', '=', 'v.department_id')->where('v.status', 'completed')->groupBy('d.code')->selectRaw('d.code, count(*) as n')->orderByDesc('n')->get()->map(fn ($r) => [$departments[$r->code], $r->n])->all();

        return [
            $this->table('activity_summary', ['indicator', 'value'], $this->indicators($this->activity())),
            $this->table('visits_over_time', [$group, 'visits'], $this->overTime($group), 'columns'),
            $this->table('by_department', ['department', 'consultations', 'share'], $this->shares($byDepartment), 'bars'),
            $this->table('by_facility', ['facility', 'visits', 'share'], $this->shares($this->byFacility()), 'bars'),
            $this->table('top_diagnoses', ['diagnosis', 'times'], $this->diagnoses(), 'bars'),
            $this->diagnosesByPerson(),
        ];
    }

    private function activity(): array
    {
        $v = $this->visits();
        $visits = (clone $v)->count();
        $served = (clone $v)->distinct()->count('v.patient_id');

        return ['visits' => $visits, 'consultations' => (clone $v)->where('v.status', 'completed')->count(), 'emergency' => (clone $v)->where('v.visit_type', 'emergency')->count(),
            'per_patient' => $served ? round($visits / $served, 2) : null];
    }

    /** Periods without visits are shown as zero, unless the list would be longer than 100 lines. */
    private function overTime(string $group): array
    {
        $start = fn (CarbonImmutable $d) => match ($group) {
            'day' => $d, 'week' => $d->startOfWeek(CarbonImmutable::MONDAY), 'month' => $d->startOfMonth(),
        };
        $format = $group === 'month' ? 'Y-m' : 'Y-m-d';
        $daily = $this->visits()->groupBy('v.visit_date')->orderBy('v.visit_date')->selectRaw('v.visit_date as d, count(*) as n')->pluck('n', 'd');
        if ($daily->isEmpty()) {
            return [];
        }
        $out = [];
        $to = CarbonImmutable::parse($this->f['to'] ?? $daily->keys()->last());
        for ($d = $start(CarbonImmutable::parse($this->f['from'] ?? $daily->keys()->first())), $i = 0; $d->lte($to) && $i <= 100; $d = $d->add(1, $group), $i++) {
            $out[$d->format($format)] = 0;
        }
        if (count($out) > 100) {
            $out = [];
        }
        foreach ($daily as $day => $n) {
            $key = $start(CarbonImmutable::parse($day))->format($format);
            $out[$key] = ($out[$key] ?? 0) + $n;
        }

        return array_map(null, array_map(strval(...), array_keys($out)), array_values($out));
    }

    private function diagnosesByPerson(): array
    {
        $groups = config('fieldcare.age_groups');
        $rows = $this->visits()->join('visit_diagnoses as vd', 'vd.visit_id', '=', 'v.id')->join('diagnoses as d', 'd.id', '=', 'vd.diagnosis_id')->leftJoin('icd10_codes as c', 'c.id', '=', 'd.icd10_code_id')
            ->selectRaw('d.id, d.name_en, d.name_ar, c.code, p.gender, '.$this->age('v.visit_date').' as age')->get()->groupBy('id')->sortByDesc->count();
        $line = function ($g) use ($groups) {
            $d = $g->first();
            $ages = array_map(fn ($range) => $g->filter(fn ($r) => $r->age !== null && $r->age >= $range[0] && $r->age <= $range[1])->count(), array_values($groups));

            return [(app()->getLocale() === 'ar' ? ($d->name_ar ?: $d->name_en) : $d->name_en).($d->code ? " ($d->code)" : ''), $g->where('gender', 'male')->count(), $g->where('gender', 'female')->count(), $g->whereNull('gender')->count(),
                ...$ages, $g->count() - array_sum($ages), $g->count()];
        };
        $table = $this->table('diagnoses_by_person', ['diagnosis'], $rows->map($line)->values()->all());
        $unknown = __('ui.unknown');
        array_push($table['head'], __('ui.genders.male'), __('ui.genders.female'), __('ui.fields.gender').": $unknown", ...array_map(fn ($g) => "\u{200E}$g\u{200E}", array_keys($groups)), ...[__('ui.age').": $unknown", __('ui.report_heads.total')]);

        return $table;
    }

    private function labs(): Builder
    {
        return $this->visits()->join('laboratory_results as l', 'l.visit_id', '=', 'v.id')->join('laboratory_tests as t', 't.id', '=', 'l.laboratory_test_id')->whereNull('l.deleted_at')->where('l.status', '!=', 'cancelled');
    }

    private function laboratoryReport(): array
    {
        $sensitive = $this->user->can('laboratory.sensitive');
        $rows = $this->labs()->groupBy('t.id', 't.name_en', 't.name_ar', 't.is_sensitive', 'l.status')->selectRaw('t.id, t.name_en, t.name_ar, t.is_sensitive, l.status, count(*) as n')->get();
        $done = $rows->where('status', 'completed')->sum('n');
        $total = $rows->sum('n');
        // Without the extra permission, sensitive tests are one line and are not named.
        $types = $rows->groupBy(fn ($r) => $r->is_sensitive && ! $sensitive ? 0 : $r->id)->map(function ($g, $id) {
            $completed = $g->where('status', 'completed')->sum('n');

            return [$id === 0 ? __('ui.sensitive_tests') : (app()->getLocale() === 'ar' ? $g[0]->name_ar : $g[0]->name_en), $g->sum('n'), $completed, $g->sum('n') - $completed];
        })->sortByDesc(1)->values()->all();
        $tables = [
            $this->table('lab_summary', ['indicator', 'value'], $this->indicators(['tests' => $total, 'tests_completed' => $done, 'tests_pending' => $total - $done, 'lab_completion' => $this->percent($done, $total)])),
            $this->table('by_test', ['test', 'total', 'completed', 'pending'], $types, 'bars'),
        ];
        if ($sensitive) {
            $loads = $this->labs()->where('t.is_sensitive', true)->where('l.status', 'completed')->selectRaw('t.id, t.name_en, t.name_ar, l.unit, l.result_operator, l.result_numeric')->get()->groupBy(fn ($r) => "$r->id|$r->unit");
            $tables[] = $this->table('viral_load', ['test', 'unit', 'completed', 'below_limit', 'without_result', 'lowest', 'median', 'highest'], $loads->map(function ($g) {
                $values = $g->filter(fn ($r) => $r->result_numeric !== null && $r->result_operator === null)->map(fn ($r) => (float) $r->result_numeric);

                return [app()->getLocale() === 'ar' ? $g[0]->name_ar : $g[0]->name_en, $g[0]->unit, $g->count(), $g->where('result_operator', '<')->count(), $g->whereNull('result_numeric')->count(), $values->min(), $values->median(), $values->max()];
            })->values()->all());
        }

        return $tables;
    }

    /** @return array<string, int> Empty mandatory fields, counted per field. */
    private function missing(Builder $patients): array
    {
        $empty = fn (string $f) => $f === 'name' ? '(p.name_ar is null and p.name_en is null)' : "p.$f is null";
        $row = (array) (clone $patients)->selectRaw(implode(', ', array_map(fn ($f) => "sum(case when {$empty($f)} then 1 else 0 end) as $f", self::MANDATORY)))->first();

        return array_map(intval(...), $row);
    }

    private function qualityReport(): array
    {
        $patients = $this->registered();
        $count = (clone $patients)->count();
        $missing = $this->missing($patients);
        $expected = $count * count(self::MANDATORY);
        $issues = DataQualityIssue::atFacility($this->f['facility'])->when($this->f['from'], fn ($q, $d) => $q->where('detected_at', '>=', $d))->when($this->f['to'], fn ($q, $d) => $q->where('detected_at', '<=', "$d 23:59:59"))->get();
        $resolved = $issues->where('status', 'resolved')->count();

        return [
            $this->table('quality_summary', ['indicator', 'value'], $this->indicators(['completeness' => $this->percent($expected - array_sum($missing), $expected), 'missing' => $this->percent(array_sum($missing), $expected),
                'incomplete' => $this->incomplete($patients), 'duplicates' => $issues->where('category', 'duplicate')->whereIn('status', DataQualityIssue::WAITING)->count(), 'issues' => $issues->count(), 'resolved' => $resolved, 'resolution_rate' => $this->percent($resolved, $issues->count())])),
            $this->table('missing_by_field', ['field', 'missing', 'share_of_patients'], array_map(fn ($f, $n) => [__("ui.fields.$f"), $n, $this->percent($n, $count)], array_keys($missing), $missing), 'bars'),
            $this->table('issues_by_status', ['status', 'issues', 'share'], $this->shares(array_map(fn ($s) => [__("ui.issue_status.$s"), $issues->where('status', $s)->count()], config('fieldcare.issue_status'))), 'bars'),
            $this->table('issues_by_rule', ['problem', 'issues', 'waiting', 'resolved', 'unverified'], $issues->groupBy('rule_code')->sortByDesc->count()->map(fn ($g, $rule) => [__("ui.rules.$rule.0"), $g->count(), $g->whereIn('status', DataQualityIssue::WAITING)->count(), $g->where('status', 'resolved')->count(), $g->where('status', 'cannot_be_verified')->count()])->values()->all()),
        ];
    }

    private function mealReport(): array
    {
        $served = $this->served();
        $activity = $this->activity();
        $people = $this->visits()->select('p.id', 'p.governorate')->distinct()->get();
        $places = array_map(fn ($g) => [__("ui.governorates.$g"), $people->where('governorate', $g)->count()], config('fieldcare.governorates'));
        $facilities = Facility::when($this->f['facility'] !== null, fn ($q) => $q->whereKey($this->f['facility']))->get()->map(function ($f) {
            $patients = $this->registered()->where('p.facility_id', $f->id);
            $count = (clone $patients)->count();
            $expected = $count * count(self::MANDATORY);

            return [$f->name, $count, $this->percent($expected - array_sum($this->missing($patients)), $expected), $this->incomplete($patients)];
        })->all();

        return [
            $this->table('utilization', ['indicator', 'value'], $this->indicators(['served' => $served['served'], 'new' => $served['new'], 'returning' => $served['returning']] + $activity)),
            $this->table('served_by_governorate', ['governorate', 'patients', 'share'], $this->shares($this->withUnknown($places, $people->count())), 'bars'),
            $this->table('completeness_by_facility', ['facility', 'registered', 'completeness', 'incomplete'], $facilities),
            ...$this->surveys(),
        ];
    }

    /** One table for each question. Answers are anonymous and are not linked to patients. */
    private function surveys(): array
    {
        $lang = app()->getLocale();
        $tables = [];
        foreach (DB::table('meal_surveys')->orderBy('id')->get() as $survey) {
            $answers = DB::table('meal_survey_responses')->where('meal_survey_id', $survey->id)->when($this->f['facility'] !== null, fn ($q) => $q->where('facility_id', $this->f['facility']))
                ->when($this->f['from'], fn ($q, $d) => $q->where('responded_on', '>=', $d))->when($this->f['to'], fn ($q, $d) => $q->where('responded_on', '<=', $d))->pluck('answers')->map(fn ($a) => json_decode($a, true));
            foreach (json_decode($survey->questions, true) as $q) {
                $given = $answers->pluck($q['code'])->filter();
                $rows = array_map(fn ($o) => [$o[$lang], $given->filter(fn ($a) => $a === $o['value'])->count()], $q['options']);
                $tables[] = $this->table('survey', ['answer', 'responses', 'share'], $given->isEmpty() ? [] : $this->shares($rows), 'bars', $survey->{"title_$lang"}.': '.$q[$lang]);
            }
        }

        return $tables;
    }
}
