<?php

namespace App\Services;

use App\Models\Patient;
use App\Models\Referral;
use App\Models\Visit;
use Illuminate\Support\Collection;

/**
 * Contents of the papers that go with a patient. They only repeat what is recorded.
 * Sensitive tests are never printed, whoever prints, because the paper leaves the system.
 */
class ClinicalPaper
{
    private const WITH = ['facility', 'department', 'diagnoses.diagnosis.icd10', 'vitalSigns', 'prescriptions.items.medication', 'laboratoryResults.test'];

    public function summary(Patient $patient): array
    {
        $patient->load('facility', 'medicalHistories');
        // The last visits, enough for the next clinician; undated ones come last.
        $visits = $patient->visits()->with(self::WITH)->where('status', '!=', 'cancelled')->orderByRaw('visit_date is null')->latest('visit_date')->latest('visit_time')->limit(10)->get();
        $total = $patient->visits()->where('status', '!=', 'cancelled')->count();

        return $this->paper(__('ui.summary_title'), $patient, [
            $this->table(__('ui.tabs.timeline'), ['visit_date', 'visit_no', 'facility_id', 'department_id', 'provider_id', 'diagnoses', 'treatment_outcome'],
                $visits->map(fn (Visit $v) => [$v->visit_date?->toDateString() ?? __('ui.no_date'), $v->visit_no, $v->facility->name, $v->department->name, $v->provider_name, $v->diagnoses->pluck('label')->join('; '), $v->treatment_outcome ? __("ui.outcomes.$v->treatment_outcome") : null]),
                $total > 10 ? __('ui.summary_last', ['n' => 10, 'total' => $total]) : null),
            ...$this->clinical($visits),
        ]);
    }

    public function letter(Referral $referral): array
    {
        $referral->load('patient.facility', 'patient.medicalHistories', 'fromFacility', 'toFacility', 'fromDepartment', 'toDepartment', 'visit.facility');
        $visit = $referral->visit->load(self::WITH);

        return $this->paper(__('ui.letter_title'), $referral->patient, [
            $this->facts(__('ui.fields.referral_no').' '.$referral->referral_no, ['referred_on' => $referral->referred_on->toDateString(),
                'from_facility_id' => collect([$referral->fromFacility->name, $referral->fromDepartment?->name])->filter()->join(' · '),
                'to_facility_id' => collect([$referral->toFacility->name, $referral->toDepartment?->name])->filter()->join(' · '),
                'referral_reason' => $referral->reason, 'notes' => $referral->notes, 'follow_up_date' => $referral->follow_up_date?->toDateString()]),
            $this->facts(__('ui.sections.visit').' '.$visit->visit_no, ['visit_date' => $visit->visit_date?->toDateString(), 'provider_id' => $visit->provider_name, 'triage' => $visit->triage ? __("ui.triage.$visit->triage") : null,
                'chief_complaint' => $visit->chief_complaint, 'symptoms' => $visit->symptoms, 'clinical_notes' => $visit->clinical_notes, 'diagnoses' => $visit->diagnoses->pluck('label')->join('; ')]),
            ...$this->clinical(collect([$visit])),
        ]) + ['signatures' => [__('ui.sign_referring'), __('ui.sign_receiving')]];
    }

    private function paper(string $title, Patient $p, array $tables): array
    {
        $code = fn (string $list, ?string $v) => $v === null ? null : __("ui.$list.$v");
        $current = $p->medicalHistories->where('is_current', true);

        return ['title' => $title, 'about' => [[__('ui.prepared'), now()->format('Y-m-d H:i')], [__('ui.prepared_by'), auth()->user()->name]], 'tables' => [
            $this->facts(__('ui.sections.identification'), ['name' => $p->name, 'patient_no' => $p->patient_no, 'mrn' => $p->mrn, 'national_id' => $p->national_id, 'date_of_birth' => $p->date_of_birth?->toDateString(),
                'age' => $p->age, 'gender' => $code('genders', $p->gender), 'phone' => $p->phone, 'facility_id' => $p->facility->name], keep: ['name', 'patient_no', 'date_of_birth']),
            // Printed even when empty: a missing allergy is not the same as no allergy.
            ['title' => __('ui.allergies'), 'head' => [], 'rows' => [[$current->where('type', 'allergy')->pluck('description')->join('; ') ?: __('ui.no_allergy_recorded')]], 'note' => null, 'alert' => $current->contains('type', 'allergy')],
            $this->table(__('ui.tabs.medical_history'), ['history_type', 'description', 'onset_date'], $current->where('type', '!=', 'allergy')->map(fn ($h) => [__("ui.history_types.$h->type"), $h->description, $h->onset_date?->toDateString()])),
            ...$tables,
        ]];
    }

    private function clinical(Collection $visits): array
    {
        return [
            $this->table(__('ui.vital_signs'), ['measured_at', 'temperature', 'pulse', 'respiratory_rate', 'blood_pressure', 'oxygen_saturation', 'weight', 'height'],
                $visits->flatMap->vitalSigns->sortByDesc('measured_at')->take(10)->map(fn ($s) => [$s->measured_at->format('Y-m-d H:i'), $s->temperature, $s->pulse, $s->respiratory_rate, $s->systolic ? "$s->systolic/$s->diastolic" : null, $s->oxygen_saturation, $s->weight, $s->height])),
            $this->table(__('ui.prescriptions'), ['prescribed_on', 'medication_id', 'dosage', 'frequency', 'route', 'duration'],
                $visits->flatMap->prescriptions->sortByDesc('prescribed_on')->flatMap(fn ($rx) => $rx->items->map(fn ($i) => [$rx->prescribed_on->toDateString(), $i->medication->label, $i->dosage, $i->frequency, __("ui.routes.$i->route"), $i->duration]))),
            $this->table(__('ui.laboratory_results'), ['collected_on', 'laboratory_test_id', 'result', 'reference_range', 'lab_status'],
                $visits->flatMap->laboratoryResults->where('test.is_sensitive', false)->where('status', '!=', 'cancelled')->sortByDesc('collected_on')
                    ->map(fn ($r) => [$r->collected_on?->toDateString() ?? '—', $r->test->name, $r->result === null ? null : trim("$r->result $r->unit"), $r->reference_range, __("ui.lab_status.$r->status")]), __('ui.sensitive_not_printed')),
        ];
    }

    private function table(string $title, array $columns, Collection $rows, ?string $note = null): array
    {
        return ['title' => $title, 'head' => array_map(fn ($c) => __("ui.fields.$c").(__('ui.vital_units')[$c] ?? null ? ' ('.__("ui.vital_units.$c").')' : ''), $columns), 'rows' => $rows->values()->all(), 'note' => null, 'text' => $note, 'empty' => __('ui.none_recorded')];
    }

    /** Label and value pairs. Empty ones are left out unless the reader must see that they are missing. */
    private function facts(string $title, array $values, array $keep = []): array
    {
        $rows = collect($values)->filter(fn ($v, $k) => ($v !== null && $v !== '') || in_array($k, $keep, true))->map(fn ($v, $k) => [__("ui.fields.$k"), $v === null ? __('ui.unknown') : (string) $v]);

        return ['title' => $title, 'head' => [], 'rows' => $rows->values()->all(), 'note' => null, 'facts' => true];
    }
}
