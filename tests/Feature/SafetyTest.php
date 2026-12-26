<?php

use App\Models\AuditLog;
use App\Models\DataQualityIssue;
use App\Models\Department;
use App\Models\Facility;
use App\Models\LaboratoryTest;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use App\Models\Visit;
use App\Models\VitalSign;
use App\Services\Backup;
use App\Services\ClinicalPaper;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->user = fn (string $who) => User::where('email', "$who@fieldcare.example")->firstOrFail();
    $this->clerk = ($this->user)('operator.north');
    $this->visit = Visit::where('facility_id', $this->clerk->facility_id)->where('status', 'completed')->whereDate('visit_date', '<', today()->subDays(3))->firstOrFail();
    $this->merge = fn (Patient $dup, array $with = []) => $with + ['with' => $dup->patient_no, 'source_document' => 'Registration forms', 'reason' => 'Same National ID card', 'same_person' => 1];
});

it('records, corrects and archives vital signs', function () {
    $url = "/visits/{$this->visit->visit_no}/vital-signs";
    $at = $this->visit->visit_date->format('Y-m-d').'T10:15';
    VitalSign::where('visit_id', $this->visit->id)->forceDelete();
    $this->actingAs($this->clerk)->get("$url/create")->assertOk();
    $this->post($url, ['measured_at' => $at, 'temperature' => '38.5', 'systolic' => 120, 'diastolic' => 80])->assertSessionHasNoErrors()->assertRedirect("/visits/{$this->visit->visit_no}");
    $v = VitalSign::where('visit_id', $this->visit->id)->sole();
    expect($v->temperature)->toBe(38.5)->and($v->created_by)->toBe($this->clerk->id);

    $before = AuditLog::count();
    $this->put("$url/$v->id", ['measured_at' => $at, 'temperature' => '38.5', 'systolic' => 120, 'diastolic' => 80])->assertSessionHasNoErrors();
    expect(AuditLog::count())->toBe($before);
    $this->put("$url/$v->id", ['measured_at' => $at, 'temperature' => '37.5', 'systolic' => 120, 'diastolic' => 80, 'reason' => 'Chart checked'])->assertSessionHasNoErrors();
    $log = AuditLog::latest('id')->first();
    expect((float) $log->old_values['temperature'])->toBe(38.5)->and((float) $log->new_values['temperature'])->toBe(37.5)->and($log->reason)->toBe('Chart checked');
    $this->get("/visits/{$this->visit->visit_no}")->assertOk()->assertSee('120/80')->assertSee('Chart checked');

    $this->delete("$url/$v->id")->assertRedirect();
    expect(VitalSign::withTrashed()->find($v->id)->trashed())->toBeTrue();
});

it('rejects measurements that cannot be right', function (array $bad, string $field) {
    $this->actingAs($this->clerk)->post("/visits/{$this->visit->visit_no}/vital-signs", $bad + ['measured_at' => $this->visit->visit_date->format('Y-m-d').'T10:15'])->assertSessionHasErrors($field);
})->with([[[], 'temperature'], [['temperature' => 385], 'temperature'], [['pulse' => 'fast'], 'pulse'], [['oxygen_saturation' => 101], 'oxygen_saturation'], [['systolic' => 80, 'diastolic' => 120], 'diastolic'],
    [['systolic' => 120], 'diastolic'], [['pulse' => 80, 'measured_at' => '2020-01-01T10:00'], 'measured_at'], [['pulse' => 80, 'measured_at' => '2099-01-01T10:00'], 'measured_at']]);

it('lets only the facility of the visit change its vital signs', function () {
    $v = VitalSign::where('visit_id', $this->visit->id)->first() ?? VitalSign::create(['visit_id' => $this->visit->id, 'measured_at' => now(), 'pulse' => 70]);
    $other = Visit::where('id', '!=', $this->visit->id)->where('facility_id', $this->clerk->facility_id)->first();
    $this->actingAs($this->clerk)->get("/visits/$other->visit_no/vital-signs/$v->id/edit")->assertNotFound();
    $this->actingAs(($this->user)('meal'))->post("/visits/{$this->visit->visit_no}/vital-signs", ['pulse' => 70])->assertForbidden();
    $city = $this->actingAs(($this->user)('operator.city'))->post("/visits/{$this->visit->visit_no}/vital-signs", ['pulse' => 70]);
    expect($city->status())->toBeIn([403, 404]);
});

it('keeps the triage level and filters by it', function () {
    $v = Visit::where('triage', 'red')->first() ?? tap(Visit::where('visit_type', 'emergency')->first())->update(['triage' => 'red']);
    $list = $this->actingAs(($this->user)('admin'))->get('/visits?triage=red')->assertOk()->viewData('visits');
    expect($list->total())->toBe(Visit::where('triage', 'red')->count())->toBeGreaterThan(0);
    $this->get("/visits/$v->visit_no")->assertSee('triage-red', false);
});

it('shows a current allergy where medication is written, and reminds when none is recorded', function () {
    $p = $this->visit->patient;
    MedicalHistory::where('patient_id', $p->id)->where('type', 'allergy')->forceDelete();
    $form = "/visits/{$this->visit->visit_no}/prescriptions/create";
    $this->actingAs($this->clerk)->get($form)->assertSee(__('ui.no_allergy_recorded'));
    $h = MedicalHistory::create(['patient_id' => $p->id, 'type' => 'allergy', 'description' => 'Penicillin X', 'is_current' => true]);
    foreach ([$form, "/visits/{$this->visit->visit_no}", "/patients/$p->patient_no"] as $url) {
        $this->get($url)->assertOk()->assertSee('Penicillin X')->assertSee('allergies', false);
    }
    $h->update(['is_current' => false]);
    $this->get($form)->assertDontSee('Penicillin X');
});

it('joins duplicate records after review, without losing anything', function () {
    $issue = DataQualityIssue::where('rule_code', 'PAT_DUPLICATE_NATIONAL_ID')->whereIn('status', DataQualityIssue::WAITING)->firstOrFail();
    $keep = $issue->patient;
    $dup = Patient::where('patient_no', $issue->details['others'][0])->firstOrFail();
    $dup->update(['phone' => '0599777666', 'city' => 'Taken city']);
    $keep->update(['phone' => '0599111222', 'city' => 'Kept city']);
    if (! $dup->visits()->exists()) {
        $this->visit->update(['patient_id' => $dup->id]);
    }
    $older = Patient::where('patient_no', '!=', $dup->patient_no)->whereKeyNot($keep->id)->first();
    $visits = $dup->visits()->pluck('id');
    $total = $keep->visits()->count() + $visits->count();
    $admin = ($this->user)('admin');

    $this->actingAs($admin)->get("/quality/$issue->issue_no")->assertSee("/patients/$keep->patient_no/merge?with=$dup->patient_no", false);
    $this->get("/patients/$keep->patient_no/merge?with=$dup->patient_no")->assertOk()->assertSee('0599777666')->assertSee('0599111222');
    $dup->update(['gender' => $keep->gender === 'male' ? 'female' : 'male']);
    $this->get("/patients/$keep->patient_no/merge?with=$dup->patient_no")->assertSee('alert-danger', false)->assertSee('two different people');
    foreach (['same_person', 'source_document', 'reason'] as $needed) {
        $this->post("/patients/$keep->patient_no/merge", ($this->merge)($dup, [$needed => '']))->assertSessionHasErrors($needed);
    }
    expect($dup->fresh()->trashed())->toBeFalse();
    $this->post("/patients/$keep->patient_no/merge", ($this->merge)($dup, ['take' => ['phone' => 'duplicate', 'city' => 'keep', 'mrn' => 'duplicate']]))->assertSessionHasNoErrors()->assertRedirect("/patients/$keep->patient_no");

    $mrn = $keep->mrn;
    $keep->refresh();
    expect($keep->phone)->toBe('0599777666')->and($keep->city)->toBe('Kept city')->and($keep->mrn)->toBe($mrn)->and($keep->visits()->count())->toBe($total)
        ->and($dup->fresh()->trashed())->toBeTrue()->and($dup->fresh()->merged_into_id)->toBe($keep->id)->and($issue->fresh()->status)->toBe('resolved')
        ->and(AuditLog::where('action', 'merged')->sole()->new_values['merged_from'])->toBe($dup->patient_no)
        ->and(AuditLog::where('record_type', 'Visit')->whereIn('record_id', $visits)->where('new_values', 'like', '%patient_id%')->count())->toBe($visits->count());
    $this->get("/patients/$dup->patient_no")->assertRedirect("/patients/$keep->patient_no");
    expect($this->get("/patients?q=$dup->patient_no")->viewData('patients')->pluck('id')->all())->toBe([$keep->id]);
    $this->get("/patients/$keep->patient_no")->assertOk()->assertSee('Registration forms');

    // A second duplicate: the first old number must follow to the last record that was kept.
    $this->post("/patients/$older->patient_no/merge", ($this->merge)($keep))->assertSessionHasNoErrors();
    expect($dup->fresh()->merged_into_id)->toBe($older->id);
});

it('joins records only for staff with the permission who can open both', function () {
    [$a, $b] = Patient::where('facility_id', $this->clerk->facility_id)->take(2)->get()->all();
    $this->actingAs($this->clerk)->get("/patients/$a->patient_no/merge")->assertForbidden();
    $this->post("/patients/$a->patient_no/merge", ($this->merge)($b))->assertForbidden();
    $officer = ($this->user)('officer.city');
    $mine = Patient::where('facility_id', $officer->facility_id)->first();
    $hidden = Patient::whereNotIn('id', Patient::visibleTo($officer)->select('id'))->first();
    $this->actingAs($officer)->get("/patients/$mine->patient_no/merge?with=$hidden->patient_no")->assertOk()->assertDontSee($hidden->name_en);
    $this->post("/patients/$mine->patient_no/merge", ($this->merge)($hidden))->assertSessionHasErrors('with');
    $this->post("/patients/$mine->patient_no/merge", ($this->merge)($mine))->assertSessionHasErrors('with');
    expect(Patient::onlyTrashed()->whereNotNull('merged_into_id')->count())->toBe(0);
});

it('lets users change their own password and signs out other devices', function () {
    $new = 'Another-pass-22';
    $this->clerk->update(['password' => 'Example-pass-1']);
    DB::table('sessions')->insert(['id' => 'other', 'user_id' => $this->clerk->id, 'payload' => '', 'last_activity' => time()]);
    $this->actingAs($this->clerk)->get('/password')->assertOk();
    $send = fn ($now, $next, $again = null) => $this->put('/password', ['current_password' => $now, 'password' => $next, 'password_confirmation' => $again ?? $next]);
    $send('wrong', $new)->assertSessionHasErrors('current_password');
    $send('Example-pass-1', 'short')->assertSessionHasErrors('password');
    $send('Example-pass-1', 'Example-pass-1')->assertSessionHasErrors('password');
    $send('Example-pass-1', $new, 'x')->assertSessionHasErrors('password');
    $send('Example-pass-1', $new)->assertSessionHasNoErrors();
    expect(Hash::check($new, $this->clerk->fresh()->password))->toBeTrue()->and(DB::table('sessions')->where('id', 'other')->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'password_changed')->sole()->toJson())->not->toContain($new);
});

it('manages facilities, departments and laboratory tests', function () {
    $this->actingAs(($this->user)('officer.city'))->get('/settings')->assertForbidden();
    $this->actingAs(($this->user)('admin'))->get('/settings')->assertOk();
    $names = ['name_en' => 'New', 'name_ar' => 'جديد', 'is_active' => 1];
    $this->post('/settings/facilities', $names + ['code' => 'HM-NG', 'facility_type' => 'clinic', 'governorate' => 'rafah'])->assertSessionHasErrors('code');
    $this->post('/settings/facilities', $names + ['code' => 'HM-RF', 'facility_type' => 'clinic', 'governorate' => 'rafah'])->assertSessionHasNoErrors();
    $f = Facility::firstWhere('code', 'HM-RF');
    $this->post("/settings/facilities/$f->id/departments", $names + ['code' => 'OPD'])->assertSessionHasNoErrors();
    $d = Department::where('facility_id', $f->id)->sole();
    $this->put("/settings/facilities/$f->id/departments/$d->id", ['name_en' => 'Clinic', 'code' => 'HACK', 'is_active' => 0] + $names)->assertSessionHasNoErrors();
    expect($d->fresh()->code)->toBe('OPD')->and($d->fresh()->is_active)->toBeFalse();
    $this->put("/settings/facilities/1/departments/$d->id", $names)->assertNotFound();
    $this->put('/settings/facilities/1', ['is_active' => 0, 'facility_type' => 'clinic', 'governorate' => 'gaza'] + $names)->assertSessionHasErrors('is_active');

    $test = LaboratoryTest::find(DB::table('laboratory_results')->value('laboratory_test_id'));
    $same = ['name_en' => $test->name_en, 'name_ar' => $test->name_ar, 'lab_category' => $test->category, 'is_active' => 1, 'is_sensitive' => 1];
    $this->put("/settings/tests/$test->id", $same + ['result_type' => $test->result_type === 'text' ? 'numeric' : 'text'])->assertSessionHasErrors('result_type');
    $this->put("/settings/tests/$test->id", $same + ['result_type' => $test->result_type])->assertSessionHasNoErrors();
    expect($test->fresh()->is_sensitive)->toBeTrue()->and(AuditLog::where('record_type', 'LaboratoryTest')->exists())->toBeTrue();
});

it('prints a summary and a referral letter without sensitive tests', function () {
    $sensitive = Visit::whereHas('laboratoryResults.test', fn ($q) => $q->where('is_sensitive', true))->whereHas('referrals')->where('status', '!=', 'cancelled')->firstOrFail();
    $name = $sensitive->laboratoryResults()->whereHas('test', fn ($q) => $q->where('is_sensitive', true))->first()->test->name;
    $this->actingAs(($this->user)('admin'));
    foreach (["/patients/{$sensitive->patient->patient_no}/summary", '/referrals/'.$sensitive->referrals->first()->referral_no.'/letter'] as $url) {
        $pdf = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect(substr($pdf->getContent(), 0, 4))->toBe('%PDF');
    }
    $paper = json_encode([app(ClinicalPaper::class)->summary($sensitive->patient), app(ClinicalPaper::class)->letter($sensitive->referrals->first())], JSON_UNESCAPED_UNICODE);
    expect($paper)->toContain($sensitive->patient->patient_no)->not->toContain($name)->and(AuditLog::where('action', 'printed')->count())->toBe(2);

    $far = Referral::whereNotIn('id', Referral::visibleTo($this->clerk)->select('id'))->firstOrFail();
    $this->actingAs($this->clerk)->get("/referrals/$far->referral_no/letter")->assertNotFound();
    $this->actingAs(($this->user)('meal'))->get("/patients/{$sensitive->patient->patient_no}/summary")->assertForbidden();
});

it('shows the new screens in Arabic without untranslated keys', function () {
    ($this->user)('admin')->update(['locale' => 'ar']);
    $this->actingAs(($this->user)('admin'));
    [$a, $b] = Patient::take(2)->get()->all();
    $this->post("/patients/$a->patient_no/merge", ($this->merge)($b));
    $c = Patient::latest('id')->first();
    $s = VitalSign::with('visit')->first();
    foreach (['/password', '/settings', '/settings/facilities/create', '/settings/facilities/1/edit', '/settings/facilities/1/departments/create', '/settings/tests/1/edit', "/patients/$a->patient_no", "/patients/$a->patient_no/merge",
        "/patients/$a->patient_no/merge?with=$c->patient_no", "/visits/{$s->visit->visit_no}", "/visits/{$s->visit->visit_no}/vital-signs/$s->id/edit", '/visits?triage=red', '/audit'] as $url) {
        $this->get($url)->assertOk()->assertSee('dir="rtl"', false)->assertDontSee('ui.');
    }
});

it('refuses to back up a database it cannot copy completely', function () {
    config(['fieldcare.backup_path' => sys_get_temp_dir().'/fieldcare-none']);
    expect(fn () => app(Backup::class)->create(3))->toThrow(RuntimeException::class)->and(app(Backup::class)->files())->toBe([]);
});
