<?php

use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->user = fn (string $who) => User::where('email', "$who@fieldcare.example")->firstOrFail();
    $this->facility = fn (string $code) => DB::table('facilities')->where('code', $code)->value('id');
    $this->input = fn (array $with = []) => $with + ['name_ar' => 'تجربة سمير المثال', 'name_en' => 'Tajriba Samir Example', 'national_id' => '000999001', 'date_of_birth' => '1990-05-10',
        'gender' => 'female', 'governorate' => 'gaza', 'registration_date' => today()->toDateString()];
});

it('registers a patient with generated numbers, at the clerk\'s own facility, and records it', function () {
    $clerk = ($this->user)('operator.north');
    $this->actingAs($clerk)->post('/patients', ($this->input)(['facility_id' => ($this->facility)('HM-GC')]))->assertRedirect('/patients/FC-000161');
    $p = Patient::firstWhere('patient_no', 'FC-000161');
    expect($p->mrn)->toBe('MRN-000161')->and($p->facility_id)->toBe($clerk->facility_id)->and($p->created_by)->toBe($clerk->id)->and($p->status)->toBe('active');
    $log = AuditLog::where('record_type', 'Patient')->where('record_id', $p->id)->sole();
    expect($log->action)->toBe('created')->and($log->user_id)->toBe($clerk->id)->and($log->new_values['date_of_birth'])->toBe('1990-05-10');
});

it('blocks a National ID that exists at another facility without revealing the name', function () {
    $other = Patient::where('facility_id', ($this->facility)('HM-CG'))->first();
    $this->actingAs(($this->user)('operator.north'))->post('/patients', ($this->input)(['national_id' => $other->national_id]))->assertSessionHasErrors('national_id');
    expect(session('errors')->first('national_id'))->toContain($other->patient_no)->not->toContain($other->name_en)
        ->and(Patient::count())->toBe(160);
});

it('asks for confirmation when a similar patient exists, despite spelling differences', function () {
    $clerk = ($this->user)('operator.north');
    Patient::create(['patient_no' => 'FC-000161', 'mrn' => 'MRN-000161', 'name_ar' => 'أحمد خالد الهادي', 'date_of_birth' => '1990-05-10', 'registration_date' => '2026-01-01', 'facility_id' => ($this->facility)('HM-CG')]);
    $input = ($this->input)(['name_ar' => 'احمد سعيد هادي', 'name_en' => null]);
    $this->actingAs($clerk)->from('/patients/create')->post('/patients', $input)->assertRedirect('/patients/create');
    expect(session('similar')[0])->toMatchArray(['no' => 'FC-000161', 'name' => null, 'born' => null, 'url' => null])->and(Patient::count())->toBe(161);
    $this->get('/patients/create')->assertSee('FC-000161')->assertSee('name="confirmed"', false);

    $this->post('/patients', $input + ['confirmed' => 1])->assertRedirect('/patients/FC-000162');
    expect(AuditLog::latest('id')->first()->reason)->toContain('FC-000161');
});

it('rejects impossible values', function (array $bad, string $field) {
    $this->actingAs(($this->user)('operator.north'))->post('/patients', ($this->input)($bad))->assertSessionHasErrors($field);
    expect(Patient::count())->toBe(160);
})->with([
    [['name_ar' => null, 'name_en' => null], 'name_ar'], [['name_ar' => 'Latin'], 'name_ar'], [['name_en' => 'عربي'], 'name_en'],
    [['date_of_birth' => null], 'date_of_birth'], [['date_of_birth' => '1800-01-01'], 'date_of_birth'], [['date_of_birth' => '2026-13-40'], 'date_of_birth'],
    [['reported_age' => 10], 'reported_age'], [['national_id' => '123'], 'national_id'], [['gender' => 'x'], 'gender'], [['governorate' => null], 'governorate'],
    [['registration_date' => '2099-01-01'], 'registration_date'], [['household_size' => 3, 'children_count' => 3], 'children_count'],
]);

it('keeps old and new values, the person and the reason for each change', function () {
    $clerk = ($this->user)('operator.north');
    $p = Patient::visibleTo($clerk)->whereNotNull('date_of_birth')->whereNotNull('mrn')->whereNotNull('governorate')->whereNotNull('gender')->first();
    $old = $p->phone;
    $same = collect($p->getAttributes())->only(['name_ar', 'name_en', 'national_id', 'reported_age', 'gender', 'nationality', 'marital_status', 'governorate', 'city', 'area', 'address', 'household_size', 'children_count', 'status'])->all()
        + ['date_of_birth' => $p->date_of_birth->toDateString(), 'registration_date' => $p->registration_date->toDateString()];
    $this->actingAs($clerk)->put("/patients/$p->patient_no", $same + ['phone' => '٠٥٩٩١٢٣٤٥٦', 'reason' => 'Form 12'])->assertSessionHasNoErrors()->assertRedirect("/patients/$p->patient_no");
    $log = AuditLog::where('record_type', 'Patient')->sole();
    expect($log->old_values)->toBe(['phone' => $old])->and($log->new_values)->toBe(['phone' => '0599123456'])->and($log->reason)->toBe('Form 12')->and($log->user_id)->toBe($clerk->id);
    $this->get("/patients/$p->patient_no")->assertSee('Form 12')->assertSee($old);
});

it('lets staff correct one field of a record that has other old problems', function () {
    $admin = ($this->user)('admin');
    foreach (['PAT_DUPLICATE_NATIONAL_ID', 'PAT_AGE_MISMATCH', 'PAT_INVALID_DOB', 'PAT_INCONSISTENT', 'PAT_MISSING_DEMOGRAPHICS', 'PAT_POSSIBLE_DUPLICATE'] as $rule) {
        $p = Patient::find(DB::table('data_quality_issues')->where('rule_code', $rule)->value('patient_id'));
        $data = array_filter($p->getAttributes(), fn ($v) => $v !== null);
        $this->actingAs($admin)->put("/patients/$p->patient_no", ['phone' => '0599000111', 'reported_age' => $p->reported_age ?? 20] + $data)->assertSessionHasNoErrors();
        expect($p->fresh()->phone)->toBe('0599000111');
    }
});

it('finds patients by number, National ID and name in either language, within reach only', function () {
    $clerk = ($this->user)('operator.north');
    $mine = Patient::where('facility_id', $clerk->facility_id)->whereNotNull('mrn')->first();
    $found = fn ($q) => $this->actingAs($clerk)->get('/patients?q='.urlencode($q))->assertOk()->viewData('patients')->pluck('patient_no');
    foreach ([strtolower($mine->patient_no), $mine->mrn, $mine->national_id, $mine->name_ar, $mine->name_en] as $q) {
        expect($found($q))->toContain($mine->patient_no);
    }
    expect($found('%'))->toBeEmpty();

    $hidden = Patient::whereNotIn('id', Patient::visibleTo($clerk)->select('id'))->first();
    expect($found($hidden->national_id))->toBeEmpty();
    $this->get("/patients/$hidden->patient_no")->assertNotFound();
    $this->get("/patients/$hidden->patient_no/edit")->assertNotFound();
    $this->put("/patients/$hidden->patient_no", ($this->input)())->assertNotFound();
});

it('gives each role only its patient and user screens', function (string $who, int $view, int $manage, int $users) {
    $this->actingAs(($this->user)($who));
    $this->get('/patients')->assertStatus($view);
    $this->get('/patients/create')->assertStatus($manage);
    $this->get('/users')->assertStatus($users);
    $this->post('/users', [])->assertStatus($users === 200 ? 302 : 403);
})->with([['admin', 200, 200, 200], ['officer.city', 200, 200, 403], ['operator.north', 200, 200, 403], ['medical.north', 200, 403, 403], ['meal', 403, 403, 403]]);

it('hides the change history from staff who only view patients', function () {
    $p = Patient::visibleTo(($this->user)('medical.north'))->first();
    $this->actingAs(($this->user)('medical.north'))->get("/patients/$p->patient_no")->assertOk()->assertDontSee('id="history"', false);
});

it('creates and updates accounts, and records it without passwords', function () {
    $this->actingAs(($this->user)('admin'));
    $new = ['name' => 'New Clerk', 'email' => 'new@fieldcare.example', 'role' => 'data_entry_operator', 'is_active' => 1, 'password' => 'Example-pass-1', 'password_confirmation' => 'Example-pass-1'];
    $this->post('/users', $new)->assertSessionHasErrors('facility_id');
    $this->post('/users', ['password' => 'short', 'password_confirmation' => 'short'] + $new)->assertSessionHasErrors('password');
    $this->post('/users', $new + ['facility_id' => ($this->facility)('HM-CG')])->assertRedirect('/users');
    $user = ($this->user)('new');
    expect($user->hasRole('data_entry_operator'))->toBeTrue()->and($user->password)->not->toBe('Example-pass-1');

    DB::table('sessions')->insert(['id' => 'x', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $this->put("/users/$user->id", ['role' => 'meal_officer', 'facility_id' => ($this->facility)('HM-CG')] + $new)->assertRedirect('/users');
    expect($user->fresh()->getRoleNames()->all())->toBe(['meal_officer'])->and($user->fresh()->facility_id)->toBeNull()
        ->and(DB::table('sessions')->where('id', 'x')->exists())->toBeFalse()
        ->and(AuditLog::where('record_type', 'User')->get()->toJson())->toContain('role_changed')->toContain('password_reset')->not->toContain($user->password);
});

it('does not let administrators lock themselves out', function () {
    $admin = ($this->user)('admin');
    $data = ['name' => 'Admin', 'email' => $admin->email, 'role' => 'administrator', 'is_active' => 1];
    $this->actingAs($admin)->put("/users/$admin->id", ['is_active' => 0] + $data)->assertSessionHasErrors('role');
    $this->put("/users/$admin->id", ['role' => 'meal_officer'] + $data)->assertSessionHasErrors('role');
    $this->put("/users/$admin->id", $data)->assertSessionHasNoErrors();
    expect($admin->fresh()->is_active)->toBeTrue()->and($admin->fresh()->hasRole('administrator'))->toBeTrue();
});

it('shows every screen in Arabic without untranslated keys', function () {
    ($this->user)('admin')->update(['locale' => 'ar']);
    $p = Patient::whereNull('mrn')->first();
    $this->actingAs(($this->user)('admin'));
    $p->update(['phone' => '0599000222']);
    foreach (['/patients', '/patients?page=2', '/patients/create', "/patients/$p->patient_no", "/patients/$p->patient_no/edit", '/users', '/users/create', '/users/1/edit'] as $url) {
        $this->get($url)->assertOk()->assertSee('dir="rtl"', false)->assertDontSee('ui.')->assertDontSee('Showing');
    }
});
