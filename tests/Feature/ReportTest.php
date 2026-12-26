<?php

use App\Models\DataQualityIssue;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Services\ReportStats;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->user = fn (string $who) => User::where('email', "$who@fieldcare.example")->firstOrFail();
    $this->report = fn (string $type, array $f = [], string $who = 'admin', string $group = 'month') => collect((new ReportStats($f + ['from' => null, 'to' => null, 'facility' => null, 'department' => null, 'gender' => null, 'age_group' => null], ($this->user)($who)))->tables($type, $group))->keyBy('key');
    $this->value = fn ($table, string $key) => collect($table['rows'])->firstWhere(0, __("ui.indicators.$key"))[1];
});

it('matches figures counted one record at a time', function () {
    [$from, $to] = [today()->subDays(120)->toDateString(), today()->subDays(10)->toDateString()];
    $facility = ($this->user)('operator.city')->facility_id;
    $f = compact('from', 'to', 'facility');
    $in = fn ($d) => $d && $d->toDateString() >= $from && $d->toDateString() <= $to;
    $visits = Visit::with('patient', 'department', 'diagnoses')->get()->filter(fn ($v) => $v->status !== 'cancelled' && $v->facility_id === $facility && $in($v->visit_date));
    $all = Visit::where('status', '!=', 'cancelled')->whereNotNull('visit_date')->get()->groupBy('patient_id');
    $served = $visits->pluck('patient_id')->unique();
    $returning = $served->filter(fn ($id) => $all[$id]->contains(fn ($v) => $v->visit_date->toDateString() < $from))->count();
    $registered = Patient::all()->filter(fn ($p) => $p->facility_id === $facility && $in($p->registration_date));
    expect($visits->count())->toBeGreaterThan(20);

    $p = ($this->report)('patients', $f);
    expect(($this->value)($p['patient_summary'], 'registered'))->toBe($registered->count())->and(($this->value)($p['patient_summary'], 'served'))->toBe($served->count());
    expect(array_column($p['new_returning']['rows'], 1))->toBe([$served->count() - $returning, $returning]);
    expect(array_sum(array_column($p['by_age']['rows'], 1)))->toBe($registered->count());
    expect($p['by_gender']['rows'][0][1])->toBe($registered->where('gender', 'male')->count());

    $a = ($this->report)('activity', $f);
    expect(($this->value)($a['activity_summary'], 'consultations'))->toBe($visits->where('status', 'completed')->count());
    expect(($this->value)($a['activity_summary'], 'per_patient'))->toBe(round($visits->count() / $served->count(), 2));
    foreach (['day' => 'Y-m-d', 'week' => null, 'month' => 'Y-m'] as $group => $format) {
        $rows = collect(($this->report)('activity', $f, 'admin', $group)['visits_over_time']['rows'])->filter(fn ($r) => $r[1])->pluck(1, 0)->all();
        expect($rows)->toBe($visits->sortBy('visit_date')->countBy(fn ($v) => $format ? $v->visit_date->format($format) : $v->visit_date->startOfWeek(1)->format('Y-m-d'))->all());
    }
    $opd = $visits->filter(fn ($v) => $v->status === 'completed' && $v->department->code === 'OPD');
    expect(collect($a['by_department']['rows'])->firstWhere(0, DB::table('departments')->where('code', 'OPD')->value('name_en'))[1])->toBe($opd->count());
    $person = $a['diagnoses_by_person']['rows'];
    expect(array_sum(array_map(fn ($r) => end($r), $person)))->toBe($visits->sum(fn ($v) => $v->diagnoses->whereNotNull('diagnosis_id')->count()));
    foreach ($person as $r) {
        expect($r[1] + $r[2] + $r[3])->toBe(end($r));
    }
    expect(($this->value)(($this->report)('activity', $f + ['department' => 'OPD'])['activity_summary'], 'visits'))->toBe($visits->filter(fn ($v) => $v->department->code === 'OPD')->count());
});

it('calculates completeness, resolution and laboratory completion', function () {
    $patients = Patient::all();
    $empty = $patients->sum(fn ($p) => count($p->missingFields()));
    $q = ($this->report)('quality');
    expect(($this->value)($q['quality_summary'], 'completeness'))->toBe(number_format(100 - $empty / ($patients->count() * 5) * 100, 1).'%');
    DataQualityIssue::first()->update(['status' => 'resolved']);
    expect(($this->value)(($this->report)('quality')['quality_summary'], 'resolution_rate'))->toBe(number_format(1 / DataQualityIssue::count() * 100, 1).'%');

    $labs = DB::table('laboratory_results as l')->join('visits as v', 'v.id', '=', 'l.visit_id')->whereNotNull('v.visit_date')->pluck('l.status');
    $l = ($this->report)('laboratory');
    expect(($this->value)($l['lab_summary'], 'tests'))->toBe($labs->count())->and(($this->value)($l['lab_summary'], 'tests_completed'))->toBe($labs->filter(fn ($s) => $s === 'completed')->count());
});

it('hides sensitive tests and patient identities from people without permission', function () {
    $this->actingAs(($this->user)('meal'));
    $names = Patient::whereNotNull('name_en')->limit(30)->pluck('name_en');
    foreach (ReportStats::TYPES as $type) {
        $page = $this->get("/reports/$type?from=&to=")->assertOk()->assertDontSee('FC-0')->assertDontSee('MRN-')->assertDontSee('Viral');
        $names->each(fn ($n) => $page->assertDontSee($n));
    }
    $this->get('/reports/laboratory?from=&to=')->assertSee('Sensitive tests (grouped)');
    $this->actingAs(($this->user)('admin'))->get('/reports/laboratory?from=&to=')->assertSee('Viral load results');
});

it('keeps facility staff inside their facility', function () {
    $clerk = ($this->user)('operator.north');
    $other = ($this->user)('operator.city')->facility_id;
    expect(($this->value)(($this->report)('activity', ['facility' => $other], 'operator.north')['activity_summary'], 'visits'))
        ->toBe(Visit::where('facility_id', $clerk->facility_id)->where('status', '!=', 'cancelled')->whereNotNull('visit_date')->count());
});

it('shows and exports every report in both languages', function (string $locale) {
    ($this->user)('admin')->update(['locale' => $locale]);
    $this->actingAs(($this->user)('admin'));
    foreach (ReportStats::TYPES as $type) {
        $this->get("/reports/$type?from=&to=")->assertOk()->assertDontSee('ui.');
        expect($this->get("/reports/$type/pdf?from=&to=")->assertOk()->assertHeader('content-type', 'application/pdf')->getContent())->toStartWith('%PDF');
        $file = $this->get("/reports/$type/excel?from=&to=")->assertOk()->getFile()->getPathname();
        expect(IOFactory::load($file)->getSheetCount())->toBeGreaterThan(2);
    }
    $file = $this->get('/reports/patients/excel?from=&to=')->getFile()->getPathname();
    expect(IOFactory::load($file)->getSheet(1)->getCell('B2')->getValue())->toEqual(Patient::count());
})->with(['ar', 'en']);

it('records anonymous survey answers and counts them', function () {
    $this->actingAs(($this->user)('meal'))->get('/reports/surveys/1')->assertOk();
    $before = ($this->report)('meal');
    $data = ['facility_id' => 1, 'responded_on' => today()->toDateString(), 'answers' => ['care' => 'poor', 'wait' => 'good', 'clear' => 'yes', 'extra' => 'x']];
    $this->post('/reports/surveys/1', ['answers' => ['care' => 'bad']] + $data)->assertSessionHasErrors('answers.care');
    $this->post('/reports/surveys/1', $data)->assertSessionHasNoErrors();
    expect(json_decode(DB::table('meal_survey_responses')->latest('id')->value('answers'), true))->toBe(['care' => 'poor', 'wait' => 'good', 'clear' => 'yes']);
    $poor = fn () => collect((new ReportStats(['from' => null, 'to' => null, 'facility' => null, 'department' => null, 'gender' => null, 'age_group' => null], ($this->user)('admin')))->tables('meal'))->where('key', 'survey')->first()['rows'][2][1];
    expect($poor())->toBe(DB::table('meal_survey_responses')->where('answers', 'like', '%"care":"poor"%')->count());
    $this->actingAs(($this->user)('operator.north'))->get('/reports/surveys/1')->assertForbidden();
});
