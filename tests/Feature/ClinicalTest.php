<?php

use App\Models\AuditLog;
use App\Models\Diagnosis;
use App\Models\LaboratoryResult;
use App\Models\LaboratoryTest;
use App\Models\Medication;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->user = fn (string $who) => User::where('email', "$who@fieldcare.example")->firstOrFail();
    $this->clerk = ($this->user)('operator.north');
    $this->patient = Patient::where('facility_id', $this->clerk->facility_id)->whereNotNull('date_of_birth')->whereNotNull('mrn')->where('registration_date', '<', today()->subDays(30)->toDateString())->first();
    $this->dept = fn (User $u, string $code = 'OPD') => DB::table('departments')->where('facility_id', $u->facility_id)->where('code', $code)->value('id');
    $this->dx = Diagnosis::whereHas('icd10', fn ($q) => $q->where('code', 'J06.9'))->first();
    $this->input = fn (array $with = []) => $with + ['visit_date' => today()->toDateString(), 'visit_time' => '07:15', 'department_id' => ($this->dept)($this->clerk), 'visit_type' => 'follow_up',
        'provider_id' => ($this->user)('medical.north')->id, 'visit_status' => 'completed', 'chief_complaint' => 'سعال', 'diagnoses' => [['diagnosis_id' => $this->dx->id, 'documented_text' => 'URTI']]];
    $this->hidden = fn () => Patient::whereNotIn('id', Patient::visibleTo($this->clerk)->select('id'))->whereNotNull('date_of_birth')->first();
});

it('records a visit with several diagnoses and keeps the change history', function () {
    $second = Diagnosis::where('id', '!=', $this->dx->id)->first();
    $this->actingAs($this->clerk)->post("/patients/{$this->patient->patient_no}/visits", ($this->input)(['diagnoses' => [['diagnosis_id' => $this->dx->id], ['documented_text' => 'Not in list'], ['diagnosis_id' => '', 'documented_text' => '']]]))
        ->assertSessionHasNoErrors();
    $v = Visit::latest('id')->first();
    expect($v->diagnoses)->toHaveCount(2)->and($v->diagnoses[0]->is_primary)->toBeTruthy()->and($v->facility_id)->toBe($this->clerk->facility_id)
        ->and($v->provider_name)->toBe('Dr. Lina Demo')->and($v->created_by)->toBe($this->clerk->id)->and($v->visit_no)->toMatch('/^V-\d{6}$/');

    $before = AuditLog::count();
    $same = ($this->input)(['diagnoses' => [['diagnosis_id' => $this->dx->id], ['documented_text' => 'Not in list']]]);
    $this->put("/visits/$v->visit_no", $same)->assertSessionHasNoErrors();
    expect(AuditLog::count())->toBe($before);

    $this->put("/visits/$v->visit_no", ['diagnoses' => [['diagnosis_id' => $second->id]], 'reason' => 'Form checked'] + $same)->assertSessionHasNoErrors();
    $log = AuditLog::latest('id')->first();
    expect($log->old_values['diagnoses'])->toContain('J06.9')->toContain('Not in list')->and($log->new_values['diagnoses'])->toContain($second->name_en)->and($log->reason)->toBe('Form checked');
    $this->get("/visits/$v->visit_no")->assertOk()->assertSee('Form checked')->assertSee('سعال');
    $this->get("/patients/{$this->patient->patient_no}")->assertOk()->assertSee($v->visit_no);
});

it('rejects visits that cannot be right', function (array $bad, string $field) {
    $count = Visit::count();
    $bad = array_map(fn ($v) => $v === 'early' ? $this->patient->registration_date->subDay()->toDateString() : $v, $bad);
    $this->actingAs($this->clerk)->post("/patients/{$this->patient->patient_no}/visits", ($this->input)($bad))->assertSessionHasErrors($field);
    expect(Visit::count())->toBe($count);
})->with([[['visit_date' => '2099-01-01'], 'visit_date'], [['visit_date' => 'early'], 'visit_date'], [['visit_date' => null], 'visit_date'], [['visit_time' => '25:00'], 'visit_time'], [['department_id' => 9999], 'department_id'],
    [['visit_type' => 'x'], 'visit_type'], [['provider_id' => null], 'provider_id'], [['diagnoses' => []], 'visit_status'], [['diagnoses' => [['diagnosis_id' => 9999]]], 'diagnoses.0.diagnosis_id'], [['follow_up_date' => '2020-01-01'], 'follow_up_date']]);

it('refuses the same visit twice and departments of other facilities', function () {
    $url = "/patients/{$this->patient->patient_no}/visits";
    $this->actingAs($this->clerk)->post($url, ($this->input)())->assertSessionHasNoErrors();
    $this->post($url, ($this->input)())->assertSessionHasErrors('visit_time');
    $this->post($url, ($this->input)(['visit_time' => '09:00', 'department_id' => ($this->dept)(($this->user)('operator.city'))]))->assertSessionHasErrors('department_id');
});

it('opens a patient of another facility with a second identifier, records it, and allows a visit', function () {
    $p = ($this->hidden)();
    $this->actingAs($this->clerk)->get("/patients/$p->patient_no")->assertNotFound();
    $this->post('/patients/open', ['patient_no' => $p->patient_no])->assertSessionHasErrors('national_id');
    $this->post('/patients/open', ['patient_no' => $p->patient_no, 'date_of_birth' => '1901-01-01'])->assertSessionHasErrors('patient_no');
    $this->get("/patients/$p->patient_no")->assertNotFound();
    $this->post('/patients/open', ['patient_no' => strtolower($p->patient_no), 'date_of_birth' => $p->date_of_birth->toDateString()])->assertRedirect("/patients/$p->patient_no");
    expect(AuditLog::where('record_type', 'Patient')->where('record_id', $p->id)->pluck('action')->all())->toBe(['open_failed', 'opened']);
    $this->get("/patients/$p->patient_no")->assertOk();

    $other = $p->visits()->where('facility_id', '!=', $this->clerk->facility_id)->first();
    $this->get("/visits/$other->visit_no")->assertOk();
    $this->get("/visits/$other->visit_no/edit")->assertForbidden();
    $this->put("/visits/$other->visit_no", ($this->input)())->assertForbidden();
    $this->post("/visits/$other->visit_no/prescriptions", [])->assertForbidden();
    $this->post("/visits/$other->visit_no/laboratory", [])->assertForbidden();

    $this->post("/patients/$p->patient_no/visits", ($this->input)())->assertSessionHasNoErrors();
    session()->forget('opened_patients');
    $this->get("/patients/$p->patient_no")->assertOk();
});

it('stops guessing at identifiers', function () {
    $p = ($this->hidden)();
    foreach (range(1, 5) as $i) {
        $this->actingAs($this->clerk)->post('/patients/open', ['patient_no' => $p->patient_no, 'national_id' => "99999999$i"]);
    }
    $this->post('/patients/open', ['patient_no' => $p->patient_no, 'national_id' => $p->national_id])->assertSessionHasErrors('patient_no');
    $this->get("/patients/$p->patient_no")->assertNotFound();
});

it('records, changes and archives a prescription', function () {
    $v = Visit::visibleTo($this->clerk)->whereNotNull('visit_date')->first();
    $med = Medication::first();
    $data = ['prescribed_on' => $v->visit_date->toDateString(), 'clinician_name' => 'Dr. Paper', 'items' => [['medication_id' => $med->id, 'dosage' => '1 tablet', 'frequency' => 'twice daily', 'route' => 'oral', 'duration' => '5 days', 'quantity' => 10]]];
    $this->actingAs($this->clerk)->post("/visits/$v->visit_no/prescriptions", ['items' => []] + $data)->assertSessionHasErrors('items');
    $this->post("/visits/$v->visit_no/prescriptions", $data)->assertSessionHasNoErrors();
    $rx = Prescription::latest('id')->first();
    expect($rx->items)->toHaveCount(1)->and($rx->clinician_name)->toBe('Dr. Paper');
    $data['items'][0]['dosage'] = '2 tablets';
    $this->put("/visits/$v->visit_no/prescriptions/$rx->id", $data)->assertSessionHasNoErrors();
    expect(AuditLog::latest('id')->first()->old_values['items'])->toContain('1 tablet');
    $this->delete("/visits/$v->visit_no/prescriptions/$rx->id")->assertRedirect();
    expect(Prescription::find($rx->id))->toBeNull()->and(Prescription::withTrashed()->find($rx->id)->items)->toHaveCount(1)->and(AuditLog::latest('id')->first()->action)->toBe('archived');
});

it('accepts numeric and text results and checks them against the status and dates', function () {
    $v = Visit::visibleTo($this->clerk)->whereNotNull('visit_date')->where('visit_date', '<', today()->subDays(5)->toDateString())->first();
    [$day, $url] = [$v->visit_date->toDateString(), "/visits/$v->visit_no/laboratory"];
    $hb = LaboratoryTest::firstWhere('code', 'HB');
    $done = ['laboratory_test_id' => $hb->id, 'lab_status' => 'completed', 'collected_on' => $day, 'result_on' => $day, 'result' => '12.5'];
    $this->actingAs($this->clerk);
    foreach ([['result' => 'high', 'e' => 'result'], ['result' => null, 'e' => 'result'], ['result_on' => $v->visit_date->subDay()->toDateString(), 'e' => 'result_on'], ['collected_on' => $v->visit_date->subDay()->toDateString(), 'e' => 'collected_on'], ['lab_status' => 'pending', 'e' => 'lab_status']] as $bad) {
        $this->post($url, $bad + $done)->assertSessionHasErrors($bad['e']);
    }
    $this->post($url, $done)->assertSessionHasNoErrors();
    $r = LaboratoryResult::latest('id')->first();
    expect($r->result)->toBe('12.5')->and($r->unit)->toBe('g/dL')->and($r->reference_range)->toBe('12.0-16.0');
    $this->put("$url/$r->id", ['result' => '<13', 'reason' => 'Lab slip'] + $done)->assertSessionHasNoErrors();
    $log = AuditLog::latest('id')->first();
    expect($r->fresh()->result)->toBe('<13')->and((float) $log->old_values['result_numeric'])->toBe(12.5)->and($log->reason)->toBe('Lab slip');
    $this->post($url, ['laboratory_test_id' => LaboratoryTest::firstWhere('code', 'CBC')->id, 'result' => 'Normal'] + $done)->assertSessionHasNoErrors();
    expect(LaboratoryResult::latest('id')->first()->result_text)->toBe('Normal');
});

it('keeps sensitive tests away from staff without permission', function () {
    $test = LaboratoryTest::firstWhere('code', 'HIVVL');
    $v = Visit::visibleTo($this->clerk)->whereNotNull('visit_date')->first();
    $r = LaboratoryResult::create(['visit_id' => $v->id, 'laboratory_test_id' => $test->id, 'status' => 'completed', 'result_numeric' => 77123, 'collected_on' => $v->visit_date, 'result_on' => $v->visit_date]);
    $this->actingAs($this->clerk);
    foreach (['/laboratory', "/visits/$v->visit_no", '/patients/'.$v->patient->patient_no] as $url) {
        $this->get($url)->assertOk()->assertDontSee('77123')->assertDontSee('HIV');
    }
    $this->get("/visits/$v->visit_no/laboratory/$r->id/edit")->assertNotFound();
    $this->post("/visits/$v->visit_no/laboratory", ['laboratory_test_id' => $test->id, 'lab_status' => 'pending'])->assertSessionHasErrors('laboratory_test_id');
    $this->actingAs(($this->user)('medical.north'))->get("/visits/$v->visit_no")->assertSee('77123');
});

it('manages the diagnosis list without inventing or changing used codes', function () {
    $new = ['name_en' => 'Test entry', 'category' => 'other', 'icd_code' => 'z00.0', 'is_active' => 1];
    $this->actingAs($this->clerk)->post('/diagnoses', $new)->assertForbidden();
    $this->actingAs(($this->user)('officer.city'));
    $this->post('/diagnoses', ['icd_code' => 'ABC'] + $new)->assertSessionHasErrors('icd_code');
    $this->post('/diagnoses', $new)->assertSessionHasErrors('icd_title');
    $this->post('/diagnoses', $new + ['icd_title' => 'General medical examination'])->assertSessionHasNoErrors();
    expect(Diagnosis::firstWhere('name_en', 'Test entry')->icd10->only('code', 'chapter'))->toBe(['code' => 'Z00.0', 'chapter' => 'XXI']);
    $this->put("/diagnoses/{$this->dx->id}", ['name_en' => $this->dx->name_en, 'category' => 'other', 'icd_code' => 'B86', 'is_active' => 1])->assertSessionHasErrors('icd_code');
    $this->get('/diagnoses?q=J06')->assertSee('J06.9')->assertDontSee('B86');
    $this->post('/medications', ['name_en' => 'Demo syrup', 'is_active' => 1])->assertSessionHasNoErrors();
});

it('adds and edits medical history', function () {
    $url = "/patients/{$this->patient->patient_no}/history";
    $this->actingAs($this->clerk)->post($url, ['history_type' => 'allergy', 'description' => 'Penicillin (documented)', 'is_current' => 1])->assertSessionHasNoErrors();
    $h = $this->patient->medicalHistories()->latest('id')->first();
    $this->put("$url/$h->id", ['history_type' => 'allergy', 'description' => 'Changed', 'is_current' => 0])->assertSessionHasNoErrors();
    expect($h->fresh()->description)->toBe('Changed');
    $other = Patient::visibleTo($this->clerk)->whereKeyNot($this->patient->id)->first();
    $this->get("/patients/$other->patient_no/history/$h->id/edit")->assertNotFound();
});

it('gives each role only its clinical screens', function (string $who, int $view, int $manage) {
    $this->actingAs(($this->user)($who));
    foreach (['/visits', '/laboratory'] as $url) {
        $this->get($url)->assertStatus($view);
    }
    $this->get('/diagnoses')->assertOk();
    $this->get('/diagnoses/create')->assertStatus($manage);
})->with([['admin', 200, 200], ['officer.city', 200, 200], ['operator.north', 200, 403], ['medical.north', 200, 403], ['meal', 403, 403]]);

it('shows every clinical screen in Arabic without untranslated keys', function () {
    ($this->user)('admin')->update(['locale' => 'ar']);
    $this->actingAs(($this->user)('admin'));
    $v = Visit::has('laboratoryResults')->has('prescriptions')->whereNotNull('visit_date')->where('status', 'completed')->first();
    [$rx, $lab, $h] = [$v->prescriptions->first(), $v->laboratoryResults->first(), DB::table('patient_medical_histories')->first()];
    $p = $v->patient->patient_no;
    $v->update(['treatment_outcome' => 'worsened', 'status' => 'open']);
    foreach (['/visits', "/visits/$v->visit_no", "/visits/$v->visit_no/edit", "/patients/$p", "/patients/$p/visits/create", "/patients/$p/history/create", '/patients/'.Patient::find($h->patient_id)->patient_no."/history/$h->id/edit", '/patients/open',
        "/visits/$v->visit_no/prescriptions/create", "/visits/$v->visit_no/prescriptions/$rx->id/edit", '/laboratory', "/visits/$v->visit_no/laboratory/create", "/visits/$v->visit_no/laboratory/$lab->id/edit", '/diagnoses', '/diagnoses/create', '/diagnoses/1/edit', '/medications', '/medications/1/edit'] as $url) {
        $this->get($url)->assertOk()->assertSee('dir="rtl"', false)->assertDontSee('ui.');
    }
});
