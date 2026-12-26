<?php

use App\Models\AuditLog;
use App\Models\FollowUp;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->user = fn (string $who) => User::where('email', "$who@fieldcare.example")->firstOrFail();
    [$this->north, $this->city, $this->central] = [($this->user)('operator.north'), ($this->user)('operator.city'), ($this->user)('operator.central')];
    $seenByCity = Patient::visibleTo($this->city)->select('id');
    $this->visit = Visit::where('facility_id', $this->north->facility_id)->whereNotNull('visit_date')->where('status', 'completed')->whereNotIn('patient_id', $seenByCity)->firstOrFail();
    $this->data = fn (array $with = []) => $with + ['referred_on' => $this->visit->visit_date->toDateString(), 'to_facility_id' => $this->city->facility_id, 'referral_reason' => 'Imaging not available'];
    $this->make = function () {
        $this->actingAs($this->north)->post("/visits/{$this->visit->visit_no}/referrals", ($this->data)())->assertSessionHasNoErrors();

        return Referral::latest('id')->first();
    };
});

it('sends a referral, opens the record to the receiving facility, and tracks each status', function () {
    $patient = '/patients/'.$this->visit->patient->patient_no;
    $this->actingAs($this->city)->get($patient)->assertNotFound();
    $r = ($this->make)();
    $url = "/referrals/$r->referral_no";
    expect($r->status)->toBe('pending')->and($r->from_department_id)->toBe($this->visit->department_id);
    $this->put("$url/status", ['referral_status' => 'accepted'])->assertSessionHasErrors('referral_status');

    $this->actingAs($this->city)->get($patient)->assertOk();
    $this->get('/referrals?direction=incoming&q='.$this->visit->patient->patient_no)->assertSee($r->referral_no);
    $this->get("$url/edit")->assertForbidden();
    $this->put("$url/status", ['referral_status' => 'completed', 'outcome' => 'x'])->assertSessionHasErrors('referral_status');
    $this->put("$url/status", ['referral_status' => 'accepted'])->assertSessionHasNoErrors();
    $this->put("$url/status", ['referral_status' => 'completed'])->assertSessionHasErrors('outcome');
    $this->put("$url/status", ['referral_status' => 'completed', 'outcome' => 'Report sent'])->assertSessionHasNoErrors();
    expect($r->fresh()->status)->toBe('completed');
    expect(AuditLog::where('record_type', 'Referral')->where('record_id', $r->id)->where('action', 'updated')->orderBy('id')->get()->map(fn ($l) => $l->old_values['status'].'>'.$l->new_values['status'])->all())->toBe(['pending>accepted', 'accepted>completed']);
    $this->put("$url/status", ['referral_status' => 'cancelled', 'status_note' => 'x'])->assertForbidden();
    $this->actingAs($this->central)->get($url)->assertNotFound();
});

it('ends access when the referral is cancelled, and asks for a reason', function () {
    $r = ($this->make)();
    $this->put("/referrals/$r->referral_no/status", ['referral_status' => 'cancelled'])->assertSessionHasErrors('status_note');
    $this->put("/referrals/$r->referral_no/status", ['referral_status' => 'cancelled', 'status_note' => 'Service available'])->assertSessionHasNoErrors();
    $this->actingAs($this->city)->get('/patients/'.$this->visit->patient->patient_no)->assertNotFound();
});

it('checks the referral details', function () {
    $url = "/visits/{$this->visit->visit_no}/referrals";
    $otherDept = DB::table('departments')->where('facility_id', $this->north->facility_id)->where('id', '!=', $this->visit->department_id)->value('id');
    $this->actingAs($this->north);
    foreach ([[['referred_on' => $this->visit->visit_date->subDay()->toDateString()], 'referred_on'], [['referral_reason' => ''], 'referral_reason'], [['to_facility_id' => 99], 'to_facility_id'], [['to_department_id' => $otherDept], 'to_department_id'],
        [['to_facility_id' => $this->north->facility_id], 'to_department_id'], [['follow_up_date' => '2020-01-01'], 'follow_up_date']] as [$bad, $field]) {
        $this->post($url, ($this->data)($bad))->assertSessionHasErrors($field);
    }
    $this->post($url, ($this->data)(['to_facility_id' => $this->north->facility_id, 'to_department_id' => $otherDept]))->assertSessionHasNoErrors();
    $this->actingAs($this->city)->post($url, ($this->data)())->assertNotFound();
});

it('creates the appointment from the visit and follows its date', function () {
    $v = $this->visit;
    $v->followUps()->forceDelete();
    $edit = fn (array $with) => $with + ['visit_date' => $v->visit_date->toDateString(), 'visit_time' => substr($v->visit_time, 0, 5), 'department_id' => $v->department_id, 'visit_type' => $v->visit_type, 'provider_id' => $v->provider_id, 'visit_status' => 'completed',
        'diagnoses' => $v->diagnoses->map->only('diagnosis_id', 'documented_text')->all()];
    [$soon, $later] = [today()->addDays(3)->toDateString(), today()->addDays(9)->toDateString()];
    $this->actingAs($this->north)->put("/visits/$v->visit_no", $edit(['follow_up_date' => $soon]))->assertSessionHasNoErrors();
    $u = FollowUp::where('visit_id', $v->id)->sole();
    expect($u->due_on->toDateString())->toBe($soon)->and($u->status)->toBe('scheduled');
    $this->put("/visits/$v->visit_no", $edit(['follow_up_date' => $later]))->assertSessionHasNoErrors();
    expect(FollowUp::where('visit_id', $v->id)->sole()->due_on->toDateString())->toBe($later);

    $this->put("/follow-ups/$u->id", ['follow_up_status' => 'missed'])->assertSessionHasErrors('follow_up_status');
    $this->put("/follow-ups/$u->id", ['follow_up_status' => 'attended'])->assertSessionHasErrors('completed_visit_id');
    $this->put("/follow-ups/$u->id", ['follow_up_status' => 'attended', 'completed_visit_id' => Visit::where('patient_id', '!=', $v->patient_id)->value('id')])->assertSessionHasErrors('completed_visit_id');
    $new = $v->replicate()->fill(['visit_no' => 'V-900000', 'visit_date' => today()]);
    $new->save();
    $this->put("/follow-ups/$u->id", ['follow_up_status' => 'attended', 'completed_visit_id' => $new->id])->assertSessionHasNoErrors();
    $this->put("/visits/$v->visit_no", $edit([]))->assertSessionHasNoErrors();
    expect($u->fresh()->status)->toBe('attended');
});

it('shows referral screens in Arabic without untranslated keys, and hides them from MEAL', function () {
    ($this->user)('admin')->update(['locale' => 'ar']);
    $this->actingAs(($this->user)('admin'));
    $r = Referral::where('status', 'pending')->firstOrFail();
    $u = FollowUp::firstOrFail();
    foreach (['/referrals', '/follow-ups', '/follow-ups?status=overdue', "/referrals/$r->referral_no", "/referrals/$r->referral_no/edit", "/visits/{$r->visit->visit_no}", "/visits/{$r->visit->visit_no}/referrals/create", "/follow-ups/$u->id/edit", '/patients/'.$u->patient->patient_no] as $url) {
        $this->get($url)->assertOk()->assertDontSee('ui.');
    }
    $this->actingAs(($this->user)('meal'))->get('/referrals')->assertForbidden();
    $this->get('/follow-ups')->assertForbidden();
});
