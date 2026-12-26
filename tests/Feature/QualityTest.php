<?php

use App\Models\AuditLog;
use App\Models\DataQualityIssue;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Services\QualityChecks;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->user = fn (string $who) => User::where('email', "$who@fieldcare.example")->firstOrFail();
    $this->issue = fn (string $rule) => DataQualityIssue::where('rule_code', $rule)->firstOrFail();
    $this->clean = fn () => Patient::whereNotIn('id', DataQualityIssue::whereNotNull('patient_id')->select('patient_id'))->whereHas('visits', fn ($q) => $q->where('status', 'completed'))->whereNotNull('date_of_birth');
});

it('finds exactly the planted mistakes, once, and changes no record', function () {
    $planted = DataQualityIssue::orderBy('fingerprint')->pluck('rule_code', 'fingerprint')->all();
    $before = [DB::table('patients')->get()->toJson(), DB::table('visits')->get()->toJson(), DB::table('laboratory_results')->get()->toJson()];
    expect(app(QualityChecks::class)->run())->toBe(['new' => 0, 'reopened' => 0]);
    DB::table('data_quality_issues')->delete();
    expect(app(QualityChecks::class)->run()['new'])->toBe(count($planted));
    expect(DataQualityIssue::orderBy('fingerprint')->pluck('rule_code', 'fingerprint')->all())->toBe($planted);
    expect([DB::table('patients')->get()->toJson(), DB::table('visits')->get()->toJson(), DB::table('laboratory_results')->get()->toJson()])->toBe($before);
});

it('finds the problems that have no planted example', function () {
    [$a, $b, $c] = ($this->clean)()->take(3)->get()->all();
    $a->delete();
    DB::table('visits')->where('id', $b->visits()->whereNotNull('visit_date')->where('status', '!=', 'cancelled')->value('id'))->update(['visit_date' => $b->registration_date->subDays(40)->toDateString()]);
    $c->update(['status' => 'deceased']);
    DB::table('visits')->where('id', $c->visits()->where('status', 'completed')->value('id'))->update(['visit_date' => today()->addDays(2)->toDateString()]);
    $r = DB::table('referrals')->where('status', '!=', 'cancelled')->first();
    DB::table('referrals')->where('id', $r->id)->update(['follow_up_date' => '2001-01-01']);
    app(QualityChecks::class)->run();
    foreach (['VIS_ARCHIVED_PATIENT' => $a->id, 'VIS_DATE_CONFLICT' => $b->id, 'PAT_INCONSISTENT' => $c->id, 'REF_DATE_CONFLICT' => $r->patient_id] as $rule => $patient) {
        expect(DataQualityIssue::where('rule_code', $rule)->where('patient_id', $patient)->exists())->toBeTrue($rule);
    }
});

it('follows the verification workflow from assignment to resolution', function () {
    $issue = ($this->issue)('VIS_MISSING_DATE');
    $visit = Visit::find($issue->record_id);
    $facility = $visit->facility_id;
    $clerk = User::role('data_entry_operator')->where('facility_id', $facility)->first();
    $url = "/quality/$issue->issue_no";
    $this->actingAs($clerk)->put($url, ['issue_status' => 'under_review'])->assertForbidden();
    $this->post('/quality/run')->assertForbidden();

    $admin = ($this->user)('admin');
    $this->actingAs($admin)->put($url, ['issue_status' => 'under_review'])->assertSessionHasErrors('assigned_to');
    $this->put($url, ['issue_status' => 'under_review', 'assigned_to' => $clerk->id])->assertSessionHasNoErrors();
    $this->actingAs($clerk)->put($url, ['issue_status' => 'resolved', 'resolution_notes' => 'x', 'source_document' => 'x'])->assertSessionHasErrors('issue_status');
    $this->put($url, ['issue_status' => 'under_review', 'resolution_notes' => 'Form found', 'source_document' => 'Visit form'])->assertSessionHasNoErrors();
    expect($issue->fresh()->assigned_to)->toBe($clerk->id);

    $done = ['issue_status' => 'resolved', 'assigned_to' => $clerk->id, 'resolution_notes' => 'Date entered from the form', 'source_document' => 'Visit form'];
    $this->actingAs($admin)->put($url, $done)->assertSessionHasErrors('issue_status');
    $visit->update(['visit_date' => $visit->patient->registration_date]);
    $this->put($url, ['source_document' => ''] + $done)->assertSessionHasErrors('source_document');
    $this->put($url, $done)->assertSessionHasNoErrors();
    expect($issue->fresh())->status->toBe('resolved')->resolved_by->toBe($admin->id)->resolved_at->not->toBeNull();
    expect(AuditLog::where('record_type', 'DataQualityIssue')->where('record_id', $issue->id)->count())->toBeGreaterThanOrEqual(3);

    $visit->update(['visit_date' => null]);
    expect(app(QualityChecks::class)->run()['reopened'])->toBe(1);
    expect($issue->fresh()->status)->toBe('open');
});

it('lets the reviewer decide about people who only look alike', function () {
    $issue = ($this->issue)('PAT_POSSIBLE_DUPLICATE');
    $this->actingAs(($this->user)('admin'))->put("/quality/$issue->issue_no", ['issue_status' => 'resolved', 'resolution_notes' => 'Two different people', 'source_document' => 'ID cards'])->assertSessionHasNoErrors();
    expect(app(QualityChecks::class)->run()['reopened'])->toBe(0);
});

it('shows each facility its own issues only', function () {
    $clerk = ($this->user)('operator.north');
    $all = DataQualityIssue::all();
    $mine = DataQualityIssue::atFacility($clerk->facility_id)->pluck('issue_no');
    expect($mine->count())->toBeGreaterThan(0)->toBeLessThan($all->count());
    $other = $all->pluck('issue_no')->diff($mine)->first();
    $this->actingAs($clerk)->get('/quality')->assertOk()->assertDontSee($other);
    $this->get("/quality/$other")->assertNotFound();
    foreach (['medical.north', 'meal'] as $who) {
        $this->actingAs(($this->user)($who))->get('/quality')->assertForbidden();
    }
});

it('shows every issue in both languages without untranslated keys', function (string $locale) {
    ($this->user)('admin')->update(['locale' => $locale]);
    $this->actingAs(($this->user)('admin'))->get('/quality')->assertOk()->assertDontSee('ui.');
    foreach (DataQualityIssue::all()->unique('rule_code') as $issue) {
        $this->get("/quality/$issue->issue_no")->assertOk()->assertDontSee('ui.');
    }
})->with(['ar', 'en']);
