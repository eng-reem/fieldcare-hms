<?php

namespace App\Services;

use App\Models\DataQualityIssue;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard figures.
 *
 * Valid visit: has a date, is not cancelled and is not archived.
 * Patients served: distinct patients with a valid visit in the period.
 * New: their first valid visit, at any facility, is in the period. Returning: it was earlier.
 * Age: on the visit date for visits, today for registrations.
 * Registration figures use the registration facility and ignore the department filter.
 */
class DashboardStats
{
    /** @param array{from: ?string, to: ?string, facility: ?int, department: ?string, gender: ?string, age_group: ?string} $f */
    public function __construct(protected array $f, protected User $user)
    {
        $this->f['facility'] = $user->facilityLimit() ?? $f['facility'];
    }

    public function all(): array
    {
        $registered = $this->registered();
        $visits = $this->visits();
        $served = (clone $visits)->distinct()->count('v.patient_id');
        $returning = $this->f['from'] ? $this->returning() : null;
        $labs = $this->visits()->join('laboratory_results as l', 'l.visit_id', '=', 'v.id')->whereNull('l.deleted_at')->where('l.status', '!=', 'cancelled');

        return [
            'cards' => [
                'registered' => (clone $registered)->count(),
                'new_today' => $this->patients()->where('p.registration_date', CarbonImmutable::today()->toDateString())->count(),
                'visits' => (clone $visits)->count(),
                'consultations' => (clone $visits)->where('v.status', 'completed')->count(),
                'served' => $served,
                'returning' => $returning,
                'labs' => (clone $labs)->count(),
                'labs_pending' => (clone $labs)->where('l.status', 'pending')->count(),
                'incomplete' => $this->incomplete($registered),
                'verification' => $this->openIssues(),
            ],
            'charts' => [
                'trend' => $this->trend(),
                'gender' => $this->byCode($registered, 'p.gender', 'genders'),
                'age' => $this->byAge($registered),
                'governorate' => $this->byCode($registered, 'p.governorate', 'governorates'),
                'facility' => $this->byFacility(),
                'diagnoses' => $this->diagnoses(),
            ],
            // Shown only to people who may see patients.
            'recentPatients' => Patient::with('facility')->visibleTo($this->user)
                ->whereIn('id', (clone $registered)->select('p.id'))->latest('registration_date')->latest('id')->limit(6)->get(),
            'recentVisits' => Visit::with('patient', 'facility')->visibleTo($this->user)
                ->whereIn('id', (clone $visits)->select('v.id'))->latest('visit_date')->latest('visit_time')->limit(6)->get(),
        ];
    }

    /** Patients served in the period whose first visit was before it. */
    protected function returning(): int
    {
        return $this->visits()->whereExists(fn ($q) => $q->from('visits as earlier')->whereColumn('earlier.patient_id', 'v.patient_id')
            ->whereNull('earlier.deleted_at')->where('earlier.status', '!=', 'cancelled')->where('earlier.visit_date', '<', $this->f['from']))->distinct()->count('v.patient_id');
    }

    protected function incomplete(Builder $patients): int
    {
        return (clone $patients)->where(fn ($q) => $q->where(fn ($n) => $n->whereNull('p.name_ar')->whereNull('p.name_en'))
            ->orWhereNull('p.date_of_birth')->orWhereNull('p.gender')->orWhereNull('p.governorate')->orWhereNull('p.mrn'))->count();
    }

    /** Patients that match the facility, gender and age filters. */
    protected function patients(): Builder
    {
        $q = DB::table('patients as p')->whereNull('p.deleted_at')->when($this->f['facility'] !== null, fn ($q) => $q->where('p.facility_id', $this->f['facility']));

        return $this->person($q, $this->age("'".CarbonImmutable::today()->toDateString()."'"));
    }

    protected function registered(): Builder
    {
        return $this->period($this->patients(), 'p.registration_date');
    }

    protected function visits(): Builder
    {
        $q = DB::table('visits as v')->join('patients as p', 'p.id', '=', 'v.patient_id')
            ->whereNull('v.deleted_at')->whereNotNull('v.visit_date')->where('v.status', '!=', 'cancelled')
            ->when($this->f['facility'] !== null, fn ($q) => $q->where('v.facility_id', $this->f['facility']))
            ->when($this->f['department'], fn ($q, $code) => $q->whereIn('v.department_id', DB::table('departments')->where('code', $code)->select('id')));

        return $this->period($this->person($q, $this->age('v.visit_date')), 'v.visit_date');
    }

    protected function period(Builder $q, string $column): Builder
    {
        return $q->when($this->f['from'], fn ($q, $d) => $q->where($column, '>=', $d))->when($this->f['to'], fn ($q, $d) => $q->where($column, '<=', $d));
    }

    protected function person(Builder $q, string $age): Builder
    {
        return $q->when($this->f['gender'], fn ($q, $g) => $q->where('p.gender', $g))
            ->when($this->f['age_group'], fn ($q, $g) => $q->whereBetween(DB::raw($age), config("fieldcare.age_groups.$g")));
    }

    /** Completed years between the date of birth and another date. $on is never user input. */
    protected function age(string $on): string
    {
        return DB::getDriverName() === 'sqlite'
            ? "(strftime('%Y', $on) - strftime('%Y', p.date_of_birth) - (strftime('%m-%d', $on) < strftime('%m-%d', p.date_of_birth)))"
            : "TIMESTAMPDIFF(YEAR, p.date_of_birth, $on)";
    }

    /** Issues still waiting, whatever the period, for patients visible under the other filters. */
    protected function openIssues(): int
    {
        return DataQualityIssue::atFacility($this->f['facility'])->whereIn('status', DataQualityIssue::WAITING)
            ->when($this->f['gender'] || $this->f['age_group'], fn ($q) => $q->whereIn('patient_id', $this->person(DB::table('patients as p'), $this->age("'".CarbonImmutable::today()->toDateString()."'"))->select('p.id')))->count();
    }

    protected function trend(): array
    {
        $daily = $this->visits()->groupBy('v.visit_date')->orderBy('v.visit_date')->selectRaw('v.visit_date as d, count(*) as n')->pluck('n', 'd');
        if ($daily->isEmpty()) {
            return [];
        }
        $from = CarbonImmutable::parse($this->f['from'] ?? $daily->keys()->first());
        $to = CarbonImmutable::parse($this->f['to'] ?? $daily->keys()->last());
        $byDay = $from->diffInDays($to) <= 31;
        $out = [];
        for ($d = $byDay ? $from : $from->startOfMonth(); $d->lte($to); $d = $byDay ? $d->addDay() : $d->addMonth()) {
            $out[$d->format($byDay ? 'Y-m-d' : 'Y-m')] = 0;
        }
        foreach ($daily as $day => $n) {
            $out[substr($day, 0, $byDay ? 10 : 7)] += $n;
        }

        return collect($out)->map(fn ($n, $key) => [
            CarbonImmutable::parse($byDay ? $key : "$key-01")->locale(app()->getLocale())->translatedFormat($byDay ? 'j M' : 'M Y'), $n,
        ])->values()->all();
    }

    protected function byCode(Builder $q, string $column, string $list): array
    {
        $rows = (clone $q)->groupBy($column)->selectRaw("$column as k, count(*) as n")->get()->mapWithKeys(fn ($r) => [$r->k ?? '' => $r->n]);
        $out = array_map(fn ($code) => [__("ui.$list.$code"), $rows[$code] ?? 0], config("fieldcare.$list"));

        return $this->withUnknown($out, $rows->sum());
    }

    protected function byAge(Builder $q): array
    {
        $age = $this->age("'".CarbonImmutable::today()->toDateString()."'");
        $rows = (clone $q)->selectRaw("$age as age")->pluck('age');
        $out = [];
        foreach (config('fieldcare.age_groups') as $label => [$min, $max]) {
            $out[] = ["\u{200E}$label\u{200E}", $rows->filter(fn ($a) => $a !== null && $a >= $min && $a <= $max)->count()];
        }

        return $this->withUnknown($out, $rows->count());
    }

    /** Keeps the total honest: records without a usable value are shown, not dropped. */
    protected function withUnknown(array $rows, int $total): array
    {
        $missing = $total - array_sum(array_column($rows, 1));

        return $missing > 0 ? [...$rows, [__('ui.unknown'), $missing]] : $rows;
    }

    protected function byFacility(): array
    {
        $name = 'fa.name_'.app()->getLocale();

        return $this->visits()->join('facilities as fa', 'fa.id', '=', 'v.facility_id')->groupBy('fa.id', $name)
            ->selectRaw("$name as k, count(*) as n")->orderByDesc('n')->get()->map(fn ($r) => [$r->k, $r->n])->all();
    }

    protected function diagnoses(): array
    {
        return $this->visits()->join('visit_diagnoses as vd', 'vd.visit_id', '=', 'v.id')->join('diagnoses as d', 'd.id', '=', 'vd.diagnosis_id')
            ->leftJoin('icd10_codes as c', 'c.id', '=', 'd.icd10_code_id')->groupBy('d.id', 'd.name_en', 'd.name_ar', 'c.code')
            ->selectRaw('d.name_en, d.name_ar, c.code, count(*) as n')->orderByDesc('n')->orderBy('d.name_en')->limit(8)->get()
            ->map(fn ($r) => [(app()->getLocale() === 'ar' ? ($r->name_ar ?: $r->name_en) : $r->name_en).($r->code ? " ($r->code)" : ''), $r->n])->all();
    }
}
