<?php

use App\Exports\TableExport;
use App\Models\AuditLog;
use App\Models\LaboratoryResult;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Services\Importer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    Storage::fake('local');
    $this->user = fn (string $who) => User::where('email', "$who@fieldcare.example")->firstOrFail();
    $this->clerk = ($this->user)('operator.north');
    $this->upload = function (string $type, array $rows, ?array $head = null) {
        $head ??= array_keys(Importer::columns($type, auth()->user()));
        $lines = array_map(fn ($r) => array_map(fn ($c) => $r[$c] ?? null, $head), $rows);
        $file = UploadedFile::fake()->createWithContent('list.xlsx', Excel::raw(new TableExport([['title' => 'x', 'head' => $head, 'rows' => $lines]]), 'Xlsx'));

        return $this->post('/imports', ['import_type' => $type, 'import_file' => $file]);
    };
    $this->batch = fn () => DB::table('import_batches')->latest('id')->first();
    $this->person = fn (array $with = []) => $with + ['name_en' => 'Import Person Demo', 'gender' => 'female', 'governorate' => 'gaza', 'date_of_birth' => '1991-02-03', 'registration_date' => today()->toDateString()];
    $this->sheet = fn ($response) => IOFactory::load($response->assertOk()->getFile()->getPathname())->getSheet(0)->toArray();
});

it('names the row when the same person is twice in one file, not a number that does not exist yet', function () {
    $this->actingAs($this->clerk);
    $next = Patient::max('patient_no');
    ($this->upload)('patients', [
        ($this->person)(['national_id' => '012345678']),
        ($this->person)(['name_en' => 'Someone Else', 'date_of_birth' => '1970-01-01', 'national_id' => '012345678']),
        ($this->person)(),
    ])->assertSessionHasNoErrors();
    $this->get('/imports/'.($this->batch)()->id)->assertOk()->assertSee('Row 2 of this file has the same National ID.')
        ->assertSee('Possible duplicate of row 2 of this file')->assertDontSee('FC-'.sprintf('%06d', (int) substr($next, 3) + 1));
});

it('checks patients first, then saves only the valid rows', function () {
    $this->actingAs($this->clerk);
    $existing = Patient::whereNotNull('national_id')->first();
    [$patients, $logs] = [Patient::count(), AuditLog::count()];
    ($this->upload)('patients', [
        ($this->person)(),
        ($this->person)(['name_en' => 'Import Person Demo']),
        ($this->person)(['name_en' => 'Other Name', 'date_of_birth' => '1980-01-01', 'national_id' => $existing->national_id]),
        ($this->person)(['name_en' => 'Bad Row', 'date_of_birth' => '03/02/1991', 'gender' => null]),
        ($this->person)(['name_en' => '=HYPERLINK("x")', 'date_of_birth' => '1970-05-05']),
        ($this->person)(['name_en' => 'Second Valid', 'date_of_birth' => '1966-07-08', 'national_id' => '012345678']),
    ])->assertSessionHasNoErrors()->assertRedirect();
    $b = ($this->batch)();
    expect([$b->total_rows, $b->duplicate_rows, $b->failed_rows, $b->status])->toBe([6, 2, 2, 'preview']);
    expect(Patient::count())->toBe($patients)->and(AuditLog::count())->toBe($logs);
    $this->get("/imports/$b->id")->assertOk()->assertSee('Second Valid')->assertSee('03/02/1991')->assertSee($existing->patient_no);

    $before = $existing->fresh()->toJson();
    $this->post("/imports/$b->id/confirm")->assertSessionHasNoErrors();
    expect(Patient::count())->toBe($patients + 2)->and(($this->batch)()->imported_rows)->toBe(2)->and($existing->fresh()->toJson())->toBe($before);
    $new = Patient::firstWhere('national_id', '012345678');
    expect($new->facility_id)->toBe($this->clerk->facility_id)->and(AuditLog::where('record_type', 'Patient')->where('record_id', $new->id)->value('reason'))->toContain('row 7');
    expect(DB::table('import_errors')->where('import_batch_id', $b->id)->distinct()->count('row_number'))->toBe(4);
    Storage::assertMissing("imports/$b->id.json");
    $this->post("/imports/$b->id/confirm")->assertSessionHasErrors();
    expect(Patient::count())->toBe($patients + 2);

    $rejected = ($this->sheet)($this->get("/imports/$b->id/rejected"));
    expect($rejected)->toHaveCount(5)->and(end($rejected[0]))->toBe('errors');
});

it('imports visits and refuses unknown patients, codes and duplicates', function () {
    $this->actingAs($this->clerk);
    $p = Patient::where('facility_id', $this->clerk->facility_id)->whereNotNull('mrn')->whereNotNull('date_of_birth')->where('registration_date', '<', today()->subDays(20)->toDateString())->first();
    $hidden = Patient::whereNotIn('id', Patient::visibleTo($this->clerk)->select('id'))->first();
    $row = ['patient' => $p->mrn, 'visit_date' => today()->subDay()->toDateString(), 'visit_time' => '06:40', 'department_code' => 'OPD', 'visit_type' => 'new', 'provider_name' => 'Dr. Paper', 'visit_status' => 'completed', 'icd10_codes' => 'J06.9; j18.9', 'documented_diagnosis' => 'URTI'];
    $count = Visit::count();
    ($this->upload)('visits', [$row, $row, ['patient' => $hidden->patient_no] + $row, ['icd10_codes' => 'X99'] + $row, ['icd10_codes' => null, 'documented_diagnosis' => null, 'visit_time' => '07:00'] + $row, ['department_code' => 'NO'] + $row]);
    $b = ($this->batch)();
    expect([$b->duplicate_rows, $b->failed_rows])->toBe([1, 4]);
    expect(DB::table('import_errors')->where('import_batch_id', $b->id)->orderBy('row_number')->pluck('column')->all())->toBe([null, 'patient', 'icd10_codes', 'visit_status', 'department_code']);
    $this->post("/imports/$b->id/confirm");
    $v = Visit::latest('id')->first();
    expect(Visit::count())->toBe($count + 1)->and($v->diagnoses)->toHaveCount(2)->and($v->provider_name)->toBe('Dr. Paper');
});

it('imports laboratory results with the rules of the form', function () {
    $this->actingAs($this->clerk);
    $v = Visit::visibleTo($this->clerk)->whereNotNull('visit_date')->whereDoesntHave('laboratoryResults')->where('status', 'completed')->first();
    $day = $v->visit_date->toDateString();
    $row = ['visit_no' => $v->visit_no, 'test_code' => 'HB', 'lab_status' => 'completed', 'collected_on' => $day, 'result_on' => $day, 'result' => '11.2'];
    $other = Visit::where('facility_id', '!=', $this->clerk->facility_id)->first();
    ($this->upload)('laboratory', [$row, $row, ['test_code' => 'GLU', 'result' => 'high'] + $row, ['test_code' => 'HIVVL'] + $row, ['visit_no' => $other->visit_no] + $row]);
    $b = ($this->batch)();
    expect([$b->duplicate_rows, $b->failed_rows])->toBe([1, 3]);
    $this->post("/imports/$b->id/confirm");
    expect(LaboratoryResult::where('visit_id', $v->id)->sole()->result)->toBe('11.2');
});

it('explains files that cannot be used and keeps imports private', function () {
    $this->actingAs($this->clerk);
    ($this->upload)('patients', [['name_en' => 'x']], ['name_en', 'gender'])->assertSessionHasErrors('import_file');
    ($this->upload)('patients', [])->assertSessionHasErrors('import_file');
    $this->post('/imports', ['import_type' => 'patients', 'import_file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHasErrors('import_file');
    ($this->upload)('patients', [($this->person)()]);
    $id = ($this->batch)()->id;
    $this->actingAs(($this->user)('operator.city'))->get("/imports/$id")->assertNotFound();
    $this->actingAs(($this->user)('admin'))->get("/imports/$id")->assertOk();
    $this->post("/imports/$id/confirm")->assertForbidden();
    DB::table('import_batches')->where('id', $id)->update(['created_at' => now()->subDays(2)]);
    expect(app(Importer::class)->clean())->toBe(1);
    Storage::assertMissing("imports/$id.json");
    foreach (Importer::TYPES as $type) {
        expect(($this->sheet)($this->get("/imports/template/$type"))[0])->toBe(array_keys(Importer::columns($type, ($this->user)('admin'))));
    }
    $this->actingAs(($this->user)('medical.north'))->get('/imports')->assertForbidden();
});

it('exports only what the user may see, with the filters, and records it', function () {
    $officer = ($this->user)('officer.city');
    $this->actingAs($officer);
    $rows = ($this->sheet)($this->get('/patients/export?gender=female'));
    expect(count($rows) - 1)->toBe(Patient::visibleTo($officer)->where('gender', 'female')->count());
    expect(AuditLog::latest('id')->first())->action->toBe('exported')->new_values->toMatchArray(['file' => 'patients.xlsx', 'gender' => 'female']);
    expect(count(($this->sheet)($this->get('/visits/export'))) - 1)->toBe(Visit::where('facility_id', $officer->facility_id)->count());
    expect(count(($this->sheet)($this->get('/laboratory/export'))) - 1)->toBe(LaboratoryResult::whereHas('visit', fn ($q) => $q->where('facility_id', $officer->facility_id))->count());
    foreach (['operator.north', 'medical.north', 'meal'] as $who) {
        foreach (['patients', 'visits', 'laboratory'] as $list) {
            $this->actingAs(($this->user)($who))->get("/$list/export")->assertForbidden();
        }
    }
});

it('shows the audit log to the right people only', function () {
    $p = Patient::visibleTo($this->clerk)->first();
    $this->actingAs($this->clerk);
    $p->update(['city' => 'Changed City']);
    $this->get('/audit')->assertForbidden();
    $this->actingAs(($this->user)('officer.city'))->get('/audit')->assertOk()->assertDontSee('Changed City');
    $this->actingAs(($this->user)('admin'))->get('/audit?record=Patient&action=updated&q='.$p->patient_no)->assertOk()->assertSee('Changed City')->assertSee($p->patient_no);
});

it('shows import and audit screens in Arabic without untranslated keys', function () {
    ($this->user)('admin')->update(['locale' => 'ar']);
    $this->actingAs(($this->user)('admin'));
    ($this->upload)('patients', [($this->person)(['facility_code' => 'HM-NG']), ($this->person)(['facility_code' => 'XX', 'gender' => 'x'])]);
    $id = ($this->batch)()->id;
    foreach (['/imports', "/imports/$id", '/audit', '/patients', '/visits', '/laboratory'] as $url) {
        $this->get($url)->assertOk()->assertDontSee('ui.');
    }
    $this->post("/imports/$id/confirm");
    $this->get("/imports/$id")->assertOk()->assertDontSee('ui.');
    $this->get('/audit')->assertOk()->assertDontSee('ui.');
});
