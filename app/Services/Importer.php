<?php

namespace App\Services;

use App\Http\Requests\PatientRequest;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Diagnosis;
use App\Models\Facility;
use App\Models\LaboratoryResult;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

/**
 * Excel import in two steps: check, then confirm.
 * The check saves every row inside a transaction and then takes it back, so it applies exactly the rules of the
 * forms and also finds duplicates between rows of the same file. Existing records are never changed.
 */
class Importer
{
    public const TYPES = ['patients', 'visits', 'laboratory'];

    public const MAX_ROWS = 1000;

    public function __construct(private PatientRegistry $registry, private ClinicalRecords $records) {}

    /** column => [rule shown in the template, allowed values] */
    public static function columns(string $type, User $user): array
    {
        $list = fn (string $name) => implode(', ', config("fieldcare.$name"));
        $limit = $user->facilityLimit();
        $facility = $limit === null ? ['facility_code' => ['required', Facility::where('is_active', true)->pluck('code')->join(', ')]] : [];

        return match ($type) {
            'patients' => [
                'name_ar' => [__('ui.or_rule', ['other' => 'name_en'])], 'name_en' => [__('ui.or_rule', ['other' => 'name_ar'])], 'national_id' => ['', '#########'], 'date_of_birth' => [__('ui.or_rule', ['other' => 'reported_age']), __('ui.date_rule')], 'reported_age' => ['', '0 - 120'],
                'gender' => ['required', $list('genders')], 'nationality' => ['', $list('nationalities')], 'marital_status' => ['', $list('marital_statuses')], 'governorate' => ['required', $list('governorates')], 'city' => [''], 'area' => [''], 'address' => [''], 'phone' => [''],
                'household_size' => ['', '1 - 60'], 'children_count' => ['', '0 - 59'], 'registration_date' => ['required', __('ui.date_rule')], 'notes' => [''],
            ] + $facility,
            'visits' => [
                'patient' => ['required', 'FC-000001 / MRN-000001'], 'visit_date' => ['required', __('ui.date_rule')], 'visit_time' => ['required', __('ui.time_rule')],
                'department_code' => ['required', Department::where('is_active', true)->when($limit !== null, fn ($q) => $q->where('facility_id', $limit))->distinct()->orderBy('code')->pluck('code')->join(', ')],
                'visit_type' => ['required', $list('visit_types')], 'provider_name' => ['required'], 'visit_status' => ['required', $list('visit_status')], 'chief_complaint' => [''], 'symptoms' => [''], 'clinical_notes' => [''],
                'icd10_codes' => [__('ui.done_rule'), 'J06.9; J18.9'], 'documented_diagnosis' => [''], 'treatment_outcome' => ['', $list('outcomes')], 'follow_up_date' => ['', __('ui.date_rule')],
            ] + $facility,
            'laboratory' => [
                'visit_no' => ['required', 'V-000001'], 'test_code' => ['required', ClinicalRecords::tests($user)->pluck('code')->join(', ')], 'lab_status' => ['required', $list('lab_status')], 'collected_on' => [__('ui.done_rule'), __('ui.date_rule')],
                'result_on' => [__('ui.done_rule'), __('ui.date_rule')], 'result' => [__('ui.done_rule')], 'unit' => [''], 'reference_range' => [''], 'notes' => [''],
            ],
        };
    }

    /** Checks an uploaded file and returns the number of its batch. */
    public function check(string $type, string $path, string $name, User $user): int
    {
        $rows = $this->read($path, $type, $user);
        $batch = DB::table('import_batches')->insertGetId(['type' => $type, 'file_name' => mb_substr($name, 0, 200), 'user_id' => $user->id, 'status' => 'preview', 'total_rows' => count($rows), 'created_at' => now(), 'updated_at' => now()]);
        Storage::put("imports/$batch.json", json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $this->process($batch, $type, $rows, $user, false);

        return $batch;
    }

    /** Saves the valid rows. Every row is checked again, because records may have changed since the preview. */
    public function confirm(int $batch, User $user): int
    {
        return Cache::lock("import-$batch", 300)->block(5, function () use ($batch, $user) {
            $row = DB::table('import_batches')->find($batch);
            if ($row->status !== 'preview' || ! Storage::exists("imports/$batch.json")) {
                throw ValidationException::withMessages(['import_file' => __('ui.import_closed')]);
            }

            return $this->process($batch, $row->type, $this->rows($batch), $user, true);
        });
    }

    public function rows(int $batch): array
    {
        return Storage::json("imports/$batch.json") ?? [];
    }

    public function discard(int $batch): void
    {
        DB::table('import_batches')->where('id', $batch)->where('status', 'preview')->update(['status' => 'discarded', 'updated_at' => now()]);
        Storage::delete("imports/$batch.json");
    }

    public function clean(): int
    {
        $old = DB::table('import_batches')->where('status', 'preview')->where('created_at', '<', now()->subDay())->pluck('id');
        $old->each(fn ($id) => $this->discard($id));

        return $old->count();
    }

    /** @var array<int, int> Patients added by the file being read: id => Excel row */
    private array $added = [];

    private int $line = 0;

    private function process(int $batch, string $type, array $rows, User $user, bool $commit): int
    {
        set_time_limit(300);
        $errors = $this->added = [];
        $count = ['invalid' => 0, 'duplicate' => 0];
        DB::beginTransaction();
        try {
            foreach ($rows as $number => $row) {
                $this->line = $number;
                try {
                    DB::transaction(fn () => $this->{$type}($row, $user, __('ui.import_reason', ['batch' => $batch, 'row' => $number])));
                } catch (ValidationException $e) {
                    $code = isset($e->errors()['duplicate']) ? 'duplicate' : 'invalid';
                    $count[$code]++;
                    foreach ($e->errors() as $column => $messages) {
                        $errors[] = ['import_batch_id' => $batch, 'row_number' => $number, 'column' => $column === 'duplicate' ? null : mb_substr($column, 0, 60), 'error_code' => $code, 'message_params' => json_encode(['text' => $messages[0]], JSON_UNESCAPED_UNICODE),
                            'row_data' => json_encode($row, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()];
                    }
                }
            }
            $commit ? DB::commit() : DB::rollBack();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        $saved = $commit ? count($rows) - array_sum($count) : 0;
        DB::transaction(function () use ($batch, $errors, $count, $saved, $commit, $type) {
            DB::table('import_errors')->where('import_batch_id', $batch)->delete();
            foreach (array_chunk($errors, 200) as $chunk) {
                DB::table('import_errors')->insert($chunk);
            }
            DB::table('import_batches')->where('id', $batch)->update(['failed_rows' => $count['invalid'], 'duplicate_rows' => $count['duplicate'], 'imported_rows' => $saved, 'status' => $commit ? 'imported' : 'preview', 'updated_at' => now()]);
            if ($commit) {
                AuditLog::record('imported', null, ['new_values' => ['file' => "$type #$batch", 'rows' => $saved]]);
            }
        });
        if ($commit) {
            Storage::delete("imports/$batch.json");
        }

        return $saved;
    }

    private function patients(array $row, User $user, string $reason): void
    {
        if ($user->facilityLimit() === null) {
            $row['facility_id'] = Facility::where('is_active', true)->where('code', strtoupper((string) $row['facility_code']))->value('id') ?? $this->fail('facility_code', __('ui.import_unknown_code', ['code' => $row['facility_code']]));
        }
        unset($row['facility_code']);
        $request = PatientRequest::create('/', 'POST', $row);
        $request->setUserResolver(fn () => $user)->setRouteResolver(fn () => null)->setContainer(app())->setRedirector(app('redirect'))->validateResolved();
        $data = $request->safe()->except('reason');
        if (! empty($data['national_id']) && $other = Patient::withTrashed()->firstWhere('national_id', $data['national_id'])) {
            isset($this->added[$other->id]) && $this->fail('duplicate', __('ui.import_same_id', ['row' => $this->added[$other->id]]));
            $this->fail('duplicate', __('ui.duplicate_national_id', ['no' => $other->patient_no, 'facility' => $other->facility->name]));
        }
        $patient = new Patient($data + ['facility_id' => $user->facilityLimit(), 'status' => 'active']);
        $patient->auditReason = $reason;
        $similar = $this->registry->save($patient, false);
        if ($similar->isNotEmpty()) {
            $this->fail('duplicate', __('ui.import_similar', ['no' => $similar->map(fn ($p) => isset($this->added[$p->id]) ? __('ui.import_row', ['row' => $this->added[$p->id]]) : $p->patient_no)->join(', ')]));
        }
        $this->added[$patient->id] = $this->line;
    }

    private function visits(array $row, User $user, string $reason): void
    {
        $no = strtoupper((string) $row['patient']);
        $patient = Patient::visibleTo($user)->where(fn ($q) => $q->where('patient_no', $no)->orWhere('mrn', $no)->orWhereHas('mergedRecords', fn ($m) => $m->where('patient_no', $no)->orWhere('mrn', $no)))->first() ?? $this->fail('patient', __('ui.import_patient_missing'));
        $facility = $user->facilityLimit() ?? Facility::where('code', strtoupper((string) $row['facility_code']))->value('id') ?? $this->fail('facility_code', __('ui.import_unknown_code', ['code' => $row['facility_code']]));
        $row['department_id'] = Department::where('facility_id', $facility)->where('code', strtoupper((string) $row['department_code']))->value('id') ?? $this->fail('department_code', __('ui.import_unknown_code', ['code' => $row['department_code']]));
        $diagnoses = [];
        foreach (array_filter(array_map(trim(...), preg_split('/[;,]/', strtoupper((string) $row['icd10_codes'])))) as $code) {
            $found = Diagnosis::where('is_active', true)->whereHas('icd10', fn ($q) => $q->where('code', $code))->pluck('id');
            $diagnoses[] = ['diagnosis_id' => $found->count() === 1 ? $found[0] : $this->fail('icd10_codes', __('ui.import_unknown_diagnosis', ['code' => $code]))];
        }
        if ($row['documented_diagnosis']) {
            $diagnoses[0]['documented_text'] = $row['documented_diagnosis'];
        }
        try {
            $this->records->enterVisit(new Visit(['patient_id' => $patient->id]), ['diagnoses' => $diagnoses, 'provider_id' => null, 'reason' => $reason] + $row, $user);
        } catch (ValidationException $e) {
            in_array(__('ui.duplicate_visit'), $e->errors()['visit_time'] ?? [], true) ? $this->fail('duplicate', __('ui.duplicate_visit')) : throw $e;
        }
    }

    private function laboratory(array $row, User $user, string $reason): void
    {
        $visit = Visit::visibleTo($user)->where('visit_no', strtoupper((string) $row['visit_no']))->first() ?? $this->fail('visit_no', __('ui.import_visit_missing'));
        $test = ClinicalRecords::tests($user)->firstWhere('code', strtoupper((string) $row['test_code'])) ?? $this->fail('test_code', __('ui.import_unknown_code', ['code' => $row['test_code']]));
        if (LaboratoryResult::where('visit_id', $visit->id)->where('laboratory_test_id', $test->id)->where('status', '!=', 'cancelled')->when($row['collected_on'], fn ($q, $d) => $q->where(fn ($q) => $q->whereDate('collected_on', $d)->orWhereNull('collected_on')))->exists()) {
            $this->fail('duplicate', __('ui.import_same_test'));
        }
        $this->records->enterResult($visit, null, ['laboratory_test_id' => $test->id, 'facility_id' => $visit->facility_id, 'reason' => $reason] + $row, $user);
    }

    private function fail(string $column, string $message): never
    {
        throw ValidationException::withMessages([$column => $message]);
    }

    /** @return array<int, array<string, ?string>> Excel row number => values, as text */
    private function read(string $path, string $type, User $user): array
    {
        try {
            $reader = IOFactory::createReader(IOFactory::identify($path, ['Xlsx', 'Csv']));
            $sheet = $reader->load($path)->getSheet(0);
        } catch (Throwable) {
            $this->fail('import_file', __('ui.import_unreadable'));
        }
        if ($sheet->getHighestDataRow() > self::MAX_ROWS + 1) {
            $this->fail('import_file', __('ui.import_too_long'));
        }
        $columns = array_keys(self::columns($type, $user));
        $head = [];
        $rows = [];
        foreach ($sheet->getRowIterator() as $line) {
            $values = [];
            foreach ($line->getCellIterator() as $letter => $cell) {
                $values[$letter] = $this->text($cell);
            }
            if (! $head) {
                $head = array_intersect(array_map(fn ($v) => strtolower((string) $v), $values), $columns);
                if ($missing = array_diff($columns, $head)) {
                    $this->fail('import_file', __('ui.import_columns', ['list' => implode(', ', $missing)]));
                }
            } elseif (array_filter($values, fn ($v) => $v !== null)) {
                $row = array_fill_keys($columns, null);
                foreach ($head as $letter => $column) {
                    $row[$column] = $values[$letter] ?? null;
                }
                $rows[$line->getRowIndex()] = $row;
            }
        }

        return $rows ?: $this->fail('import_file', __('ui.import_empty'));
    }

    /** Real Excel dates and times become text in the format of the forms. Dates typed as other text are left alone, and the check rejects them. */
    private function text(Cell $cell): ?string
    {
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();
        if (is_numeric($value) && Date::isDateTime($cell)) {
            return Date::excelToDateTimeObject((float) $value)->format($value < 1 ? 'H:i' : 'Y-m-d');
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
