<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\ArabicName;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Roles plus fictional demonstration data. Every name and identifier here is synthetic. */
class DatabaseSeeder extends Seeder
{
    /** Sign-in password of every demo account. Local demonstration only. */
    private const DEMO_PASSWORD = 'FieldCare-Demo-2026';

    // name, e-mail, role, facility (null: works across the organisation)
    private const USERS = [
        ['Rana Demo', 'admin@fieldcare.example', 'administrator', null],
        ['Yousef Demo', 'meal@fieldcare.example', 'meal_officer', null],
        ['Sami Demo', 'operator.north@fieldcare.example', 'data_entry_operator', 'HM-NG'],
        ['Maha Demo', 'operator.city@fieldcare.example', 'data_entry_operator', 'HM-GC'],
        ['Adel Demo', 'operator.central@fieldcare.example', 'data_entry_operator', 'HM-CG'],
        ['Huda Demo', 'officer.city@fieldcare.example', 'data_entry_officer', 'HM-GC'],
        ['Dr. Lina Demo', 'medical.north@fieldcare.example', 'medical_staff', 'HM-NG'],
        ['Dr. Omar Demo', 'medical.city@fieldcare.example', 'medical_staff', 'HM-GC'],
        ['Dr. Salma Demo', 'medical.central@fieldcare.example', 'medical_staff', 'HM-CG'],
    ];

    private const DEPARTMENTS = [
        'ER' => ['Emergency', 'الطوارئ'], 'OPD' => ['Outpatient', 'العيادات الخارجية'], 'PED' => ['Paediatrics', 'الأطفال'],
        'MAT' => ['Maternity', 'الأمومة'], 'SUR' => ['Surgery', 'الجراحة'], 'NUT' => ['Nutrition', 'التغذية'], 'MH' => ['Mental health', 'الصحة النفسية'],
    ];

    private const FACILITIES = [
        ['HM-NG', 'HopeMed North Gaza Field Hospital', 'مستشفى هوب ميد الميداني - شمال غزة', 'field_hospital', 'north_gaza', ['ER', 'OPD', 'PED', 'MAT', 'SUR', 'NUT']],
        ['HM-GC', 'HopeMed Gaza City Medical Center', 'مركز هوب ميد الطبي - مدينة غزة', 'medical_center', 'gaza', ['ER', 'OPD', 'PED', 'MAT', 'SUR', 'NUT', 'MH']],
        ['HM-CG', 'HopeMed Central Gaza Clinic', 'عيادة هوب ميد - وسط غزة', 'clinic', 'deir_al_balah', ['OPD', 'PED', 'MAT', 'NUT']],
    ];

    // code, title, Arabic title, chapter, category, department, min age, max age, gender, medications, laboratory tests
    private const DIAGNOSES = [
        ['J06.9', 'Acute upper respiratory infection, unspecified', 'عدوى حادة في الجهاز التنفسي العلوي، غير محددة', 'X', 'respiratory', 'OPD', 0, 90, null, ['PARA'], []],
        ['J18.9', 'Pneumonia, unspecified', 'التهاب رئوي، غير محدد', 'X', 'respiratory', 'PED', 0, 14, null, ['AMOX', 'PARA'], ['CBC']],
        ['A09', 'Other gastroenteritis and colitis of infectious and unspecified origin', 'التهاب المعدة والأمعاء والقولون المعدي وغير المحدد', 'I', 'infectious', 'PED', 0, 14, null, ['ORS', 'ZINC'], []],
        ['B86', 'Scabies', 'الجرب', 'I', 'skin', 'OPD', 0, 90, null, ['PERM'], []],
        ['L01.0', 'Impetigo', 'القوباء', 'XII', 'skin', 'PED', 0, 14, null, ['AMOX'], []],
        ['I10', 'Essential (primary) hypertension', 'ارتفاع ضغط الدم الأساسي', 'IX', 'chronic_disease', 'OPD', 35, 90, null, ['AMLO'], ['CREA']],
        ['E11.9', 'Type 2 diabetes mellitus without complications', 'السكري من النوع الثاني دون مضاعفات', 'IV', 'chronic_disease', 'OPD', 35, 90, null, ['METF'], ['GLU', 'CREA']],
        ['D50.9', 'Iron deficiency anaemia, unspecified', 'فقر الدم بعوز الحديد، غير محدد', 'III', 'nutrition', 'OPD', 5, 60, null, ['IRON'], ['HB', 'CBC']],
        ['E44.0', 'Moderate protein-energy malnutrition', 'سوء تغذية متوسط بالبروتين والطاقة', 'IV', 'nutrition', 'NUT', 0, 5, null, [], ['HB']],
        ['J45.9', 'Asthma, unspecified', 'الربو، غير محدد', 'X', 'respiratory', 'ER', 3, 70, null, ['SALB'], []],
        ['N39.0', 'Urinary tract infection, site not specified', 'عدوى المسالك البولية، غير محددة الموضع', 'XIV', 'genitourinary', 'OPD', 10, 80, 'female', ['PARA'], ['CBC']],
        ['S61.9', 'Open wound of wrist and hand part, part unspecified', 'جرح مفتوح في الرسغ واليد، جزء غير محدد', 'XIX', 'injury', 'ER', 5, 70, null, ['PARA'], []],
        ['S82.2', 'Fracture of shaft of tibia', 'كسر جسم الظنبوب', 'XIX', 'injury', 'SUR', 8, 70, null, ['PARA'], ['CBC']],
        ['Z34.9', 'Supervision of normal pregnancy, unspecified', 'متابعة حمل طبيعي، غير محددة', 'XXI', 'maternal_health', 'MAT', 18, 44, 'female', ['IRON'], ['HB']],
        ['F43.1', 'Post-traumatic stress disorder', 'اضطراب الكرب التالي للصدمة', 'V', 'mental_health', 'MH', 10, 70, null, [], []],
        ['B18.1', 'Chronic viral hepatitis B without delta-agent', 'التهاب الكبد الفيروسي المزمن ب دون العامل دلتا', 'I', 'infectious', 'OPD', 20, 75, null, [], ['HBVL', 'LFT']],
    ];

    // code, name, Arabic name, form, strength
    private const MEDICATIONS = [
        ['PARA', 'Paracetamol', 'باراسيتامول', 'tablet', '500 mg'], ['AMOX', 'Amoxicillin', 'أموكسيسيلين', 'suspension', '250 mg/5 ml'],
        ['ORS', 'Oral rehydration salts', 'أملاح الإماهة الفموية', 'sachet', '1 L'], ['ZINC', 'Zinc sulfate', 'كبريتات الزنك', 'tablet', '20 mg'],
        ['PERM', 'Permethrin', 'بيرميثرين', 'cream', '5%'], ['AMLO', 'Amlodipine', 'أملوديبين', 'tablet', '5 mg'],
        ['METF', 'Metformin', 'ميتفورمين', 'tablet', '500 mg'], ['IRON', 'Ferrous sulfate + folic acid', 'كبريتات الحديدوز وحمض الفوليك', 'tablet', '60 mg + 0.4 mg'],
        ['SALB', 'Salbutamol', 'سالبوتامول', 'inhaler', '100 mcg'],
    ];

    // code, name, Arabic name, category, type, unit, reference range, sensitive, demo minimum, demo maximum
    private const TESTS = [
        ['CBC', 'Complete Blood Count (CBC)', 'تعداد الدم الكامل', 'haematology', 'text', null, null, false, 0, 0],
        ['HB', 'Hemoglobin (Hb)', 'الهيموغلوبين', 'haematology', 'numeric', 'g/dL', '12.0-16.0', false, 80, 150],
        ['GLU', 'Blood Glucose', 'سكر الدم', 'biochemistry', 'numeric', 'mg/dL', '70-100', false, 800, 2400],
        ['CREA', 'Creatinine', 'الكرياتينين', 'biochemistry', 'numeric', 'mg/dL', '0.6-1.2', false, 5, 18],
        ['LFT', 'Liver Function Tests', 'وظائف الكبد', 'biochemistry', 'text', null, null, false, 0, 0],
        ['VL', 'Viral Load', 'الحمل الفيروسي', 'virology', 'numeric', 'copies/mL', null, true, 200, 90000],
        ['HIVVL', 'HIV Viral Load', 'الحمل الفيروسي لفيروس نقص المناعة البشرية', 'virology', 'numeric', 'copies/mL', null, true, 200, 90000],
        ['HBVL', 'Hepatitis Viral Load', 'الحمل الفيروسي لالتهاب الكبد', 'virology', 'numeric', 'IU/mL', null, true, 200, 90000],
    ];

    private const MALE = [['أحمد', 'Ahmad'], ['محمود', 'Mahmoud'], ['خالد', 'Khaled'], ['يوسف', 'Yousef'], ['سامر', 'Samer'], ['إبراهيم', 'Ibrahim'], ['طارق', 'Tareq'], ['كريم', 'Karim'], ['نادر', 'Nader'], ['زياد', 'Ziad'], ['باسل', 'Basel'], ['آدم', 'Adam']];

    private const FEMALE = [['مريم', 'Mariam'], ['سارة', 'Sara'], ['هدى', 'Huda'], ['ليلى', 'Layla'], ['نور', 'Nour'], ['آية', 'Aya'], ['رنا', 'Rana'], ['سلمى', 'Salma'], ['دعاء', 'Doaa'], ['فاطمة', 'Fatima'], ['جنى', 'Jana'], ['أمل', 'Amal']];

    private const FAMILY = [['الزيتوني', 'Al-Zaytouni'], ['البحري', 'Al-Bahri'], ['الورد', 'Al-Ward'], ['النخيل', 'Al-Nakheel'], ['السهل', 'Al-Sahel'], ['الياسمين', 'Al-Yasmin'], ['القمر', 'Al-Qamar'], ['الرمان', 'Al-Rumman'], ['الجبل', 'Al-Jabal'], ['النجوم', 'Al-Nujoum']];

    private CarbonImmutable $today;

    private array $counters = [];

    private array $providers = [];

    private array $facilities = [];

    private array $departments = [];

    private array $diagnoses = [];

    public function run(): void
    {
        $this->roles();
        if (app()->isProduction()) {
            return; // Demo accounts and demo records never go into a live system.
        }
        if (DB::table('patients')->exists()) {
            throw new RuntimeException('Patients already exist. Use "php artisan migrate:fresh --seed" on a demo database.');
        }
        mt_srand(2026);
        $this->today = CarbonImmutable::today();
        DB::transaction(function () {
            $this->reference();
            $this->patients();
            $this->qualityExamples();
            $this->surveys();
            $this->vitals();
        });
    }

    private function roles(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (config('fieldcare.permissions') as $name) {
            Permission::findOrCreate($name, 'web');
        }
        foreach (config('fieldcare.roles') as $name => $permissions) {
            Role::findOrCreate($name, 'web')->syncPermissions($permissions);
        }
    }

    private function reference(): void
    {
        foreach (self::FACILITIES as [$code, $en, $ar, $type, $governorate, $departments]) {
            $id = $this->add('facilities', ['code' => $code, 'name_en' => $en, 'name_ar' => $ar, 'type' => $type, 'governorate' => $governorate]);
            $this->facilities[$code] = $id;
            foreach ($departments as $d) {
                $this->departments[$id][$d] = $this->add('departments', ['facility_id' => $id, 'code' => $d, 'name_en' => self::DEPARTMENTS[$d][0], 'name_ar' => self::DEPARTMENTS[$d][1]]);
            }
        }
        $password = Hash::make(self::DEMO_PASSWORD);
        foreach (self::USERS as [$name, $email, $role, $facility]) {
            $user = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'facility_id' => $this->facilities[$facility] ?? null]);
            $user->assignRole($role);
            if ($role === 'medical_staff') {
                $this->providers[$user->facility_id] = $user;
            }
        }
        foreach (self::DIAGNOSES as $d) {
            $icd = $this->add('icd10_codes', ['code' => $d[0], 'title_en' => $d[1], 'title_ar' => $d[2], 'chapter' => $d[3]]);
            $this->diagnoses[$d[0]] = $this->add('diagnoses', ['name_en' => $d[1], 'name_ar' => $d[2], 'icd10_code_id' => $icd, 'category' => $d[4]]);
        }
        foreach (self::MEDICATIONS as [$code, $en, $ar, $form, $strength]) {
            $this->add('medications', ['code' => $code, 'name_en' => $en, 'name_ar' => $ar, 'form' => $form, 'strength' => $strength]);
        }
        foreach (self::TESTS as $t) {
            $this->add('laboratory_tests', ['code' => $t[0], 'name_en' => $t[1], 'name_ar' => $t[2], 'category' => $t[3], 'result_type' => $t[4], 'unit' => $t[5], 'reference_range' => $t[6], 'is_sensitive' => $t[7]]);
        }
    }

    private function patients(): void
    {
        // Registration days over the last year, oldest first; the last four patients register today.
        $days = array_map(fn () => mt_rand(1, 360), range(1, 156));
        rsort($days);
        $medications = DB::table('medications')->pluck('id', 'code');
        $tests = DB::table('laboratory_tests')->pluck('id', 'code');

        foreach ([...$days, 0, 0, 0, 0] as $i => $ago) {
            $registered = $this->today->subDays($ago);
            $gender = mt_rand(1, 100) <= 54 ? 'female' : 'male';
            [$min, $max] = $this->pick([[0, 4], [0, 4], [5, 14], [5, 14], [15, 24], [25, 49], [25, 49], [25, 49], [50, 59], [60, 85]]);
            $born = $registered->subYears(mt_rand($min, $max))->subDays(mt_rand(1, 360));
            $age = (int) $born->diffInYears($registered);
            $first = $this->pick($gender === 'male' ? self::MALE : self::FEMALE);
            [$father, $family] = [$this->pick(self::MALE), $this->pick(self::FAMILY)];
            $facility = $this->pick(['HM-NG', 'HM-NG', 'HM-GC', 'HM-GC', 'HM-GC', 'HM-CG']);
            $nameAr = "$first[0] $father[0] $family[0]";
            $household = mt_rand(2, 10);
            $patient = $this->add('patients', [
                'patient_no' => $this->number('FC'), 'mrn' => sprintf('MRN-%06d', $i + 1),
                'name_ar' => $nameAr, 'name_en' => "$first[1] $father[1] $family[1]", 'name_key' => ArabicName::normalise($nameAr),
                'national_id' => sprintf('000%06d', $i * 37 + 1001), 'date_of_birth' => $born->toDateString(), 'reported_age' => $age,
                'gender' => $gender, 'nationality' => 'palestinian',
                'marital_status' => $age < 18 ? 'single' : $this->pick(['single', 'married', 'married', 'married', 'widowed', 'divorced']),
                'governorate' => $this->pick(['gaza', 'gaza', 'gaza', 'khan_younis', 'khan_younis', 'deir_al_balah', 'deir_al_balah', 'north_gaza', 'rafah']),
                'city' => 'Demo district '.mt_rand(1, 6), 'area' => 'Block '.mt_rand(1, 20), 'address' => 'Demo shelter '.mt_rand(1, 40),
                'phone' => sprintf('0000-%06d', $i + 1), 'household_size' => $household, 'children_count' => mt_rand(0, $household - 1),
                'registration_date' => $registered->toDateString(), 'facility_id' => $this->facilities[$facility],
                'status' => mt_rand(1, 100) <= 95 ? 'active' : 'inactive',
            ]);
            $this->visits($patient, $facility, $registered, $age, $gender, $medications, $tests);
        }
    }

    private function visits(int $patient, string $facility, CarbonImmutable $date, int $age, string $gender, $medications, $tests): void
    {
        $options = array_values(array_filter(self::DIAGNOSES, fn ($d) => $age >= $d[6] && $age <= $d[7] && (! $d[8] || $d[8] === $gender)));
        $main = $this->pick($options);
        if (in_array($main[4], ['chronic_disease', 'maternal_health'], true)) {
            $this->add('patient_medical_histories', ['patient_id' => $patient, 'type' => $main[4] === 'chronic_disease' ? 'chronic_condition' : 'other', 'description' => $main[1], 'is_current' => true]);
        }
        $followUp = null;
        for ($n = 0, $total = $this->pick([1, 1, 2, 2, 3, 4, 5]); $n < $total && $date->lte($this->today); $n++) {
            $d = $n === 0 || mt_rand(1, 100) <= 60 ? $main : $this->pick($options);
            $day = $date->toDateString();
            // Some later visits take place at another facility of the organisation, under the same patient record.
            $f = $this->facilities[$n && mt_rand(1, 100) <= 20 ? $this->pick(array_keys($this->facilities)) : $facility];
            $next = $date->addDays(mt_rand(7, 60));
            $status = mt_rand(1, 100) <= 4 ? 'cancelled' : ($date->isSameDay($this->today) ? 'open' : 'completed');
            $provider = $this->providers[$f];
            $department = $this->departments[$f][$d[5]] ?? $this->departments[$f]['OPD'];
            $planned = $status === 'completed' && $n + 1 < $total;
            $visit = $this->add('visits', [
                'visit_no' => $this->number('V'), 'patient_id' => $patient, 'visit_date' => $day, 'visit_time' => sprintf('%02d:%02d', mt_rand(8, 14), mt_rand(0, 59)),
                'facility_id' => $f, 'department_id' => $department, 'visit_type' => $d[5] === 'ER' ? 'emergency' : ($n ? 'follow_up' : 'new'),
                'provider_id' => $provider->id, 'provider_name' => $provider->name, 'status' => $status,
                'chief_complaint' => 'Demo entry: complaint as written on the paper form', 'clinical_notes' => 'Fictional demonstration note.',
                'treatment_outcome' => $status === 'completed' ? $this->pick(['improved', 'improved', 'recovered', 'unchanged']) : null,
                'follow_up_date' => $planned ? $next->toDateString() : null,
            ]);
            if ($followUp && $status !== 'cancelled') {
                DB::table('follow_ups')->where('id', $followUp)->update(['status' => 'attended', 'completed_visit_id' => $visit]);
            }
            $followUp = $planned ? $this->add('follow_ups', ['patient_id' => $patient, 'visit_id' => $visit, 'due_on' => $next->toDateString(), 'status' => $next->lt($this->today) ? 'missed' : 'scheduled']) : null;
            $date = $next;
            if ($status === 'cancelled') {
                continue;
            }
            $this->add('visit_diagnoses', ['visit_id' => $visit, 'diagnosis_id' => $this->diagnoses[$d[0]], 'documented_text' => $d[1], 'is_primary' => true]);
            if ($d[9]) {
                $rx = $this->add('prescriptions', ['prescription_no' => $this->number('RX'), 'visit_id' => $visit, 'prescribed_on' => $day, 'clinician_id' => $provider->id, 'clinician_name' => $provider->name]);
                foreach ($d[9] as $m) {
                    $this->add('prescription_items', ['prescription_id' => $rx, 'medication_id' => $medications[$m], 'dosage' => 'As documented (demo)', 'frequency' => 'As documented (demo)',
                        'route' => ['PERM' => 'topical', 'SALB' => 'inhalation'][$m] ?? 'oral', 'duration' => 'As documented (demo)', 'quantity' => mt_rand(1, 30)]);
                }
            }
            foreach ($d[10] as $code) {
                $t = collect(self::TESTS)->firstWhere(0, $code);
                $done = $status === 'completed' && CarbonImmutable::parse($day)->lt($this->today->subDays(3));
                $this->add('laboratory_results', [
                    'visit_id' => $visit, 'laboratory_test_id' => $tests[$code], 'collected_on' => $day,
                    'result_on' => $done ? CarbonImmutable::parse($day)->addDays(mt_rand(0, 2))->toDateString() : null,
                    'result_numeric' => $done && $t[4] === 'numeric' ? mt_rand($t[8], $t[9]) / 10 : null,
                    'result_text' => $done && $t[4] === 'text' ? 'Recorded on the attached form (demo)' : null,
                    'unit' => $t[5], 'reference_range' => $t[6], 'status' => $done ? 'completed' : 'pending', 'facility_id' => $f,
                ]);
            }
            if (in_array($d[5], ['SUR', 'MH'], true) || $d[0] === 'B18.1') {
                $state = $this->pick(['pending', 'accepted', 'completed', 'completed', 'cancelled']);
                $this->add('referrals', ['referral_no' => $this->number('REF'), 'patient_id' => $patient, 'visit_id' => $visit, 'referred_on' => $day, 'from_facility_id' => $f,
                    'to_facility_id' => $this->facilities[$f === $this->facilities['HM-GC'] ? 'HM-NG' : 'HM-GC'], 'from_department_id' => $department, 'reason' => 'Specialist review requested (demo)', 'status' => $state,
                    'outcome' => $state === 'completed' ? 'Report received (demo)' : null]);
            }
        }
    }

    /** Deliberate mistakes, each with the issue that the quality checks should raise for it. */
    private function qualityExamples(): void
    {
        $p = DB::table('patients')->orderBy('id')->skip(128)->take(13)->get()->values();
        $broken = [
            [0, 'PAT_MISSING_DEMOGRAPHICS', 'missing', ['date_of_birth' => null, 'reported_age' => null]],
            [1, 'PAT_MISSING_DEMOGRAPHICS', 'missing', ['gender' => null]],
            [2, 'PAT_MISSING_DEMOGRAPHICS', 'missing', ['governorate' => null]],
            [3, 'PAT_MISSING_DEMOGRAPHICS', 'missing', ['date_of_birth' => null, 'governorate' => null]],
            [4, 'PAT_MISSING_MRN', 'missing', ['mrn' => null]],
            [5, 'PAT_MISSING_MRN', 'missing', ['mrn' => null]],
            [6, 'PAT_INVALID_DOB', 'discrepancy', ['date_of_birth' => $this->today->addYear()->toDateString()]],
            [7, 'PAT_AGE_MISMATCH', 'discrepancy', ['reported_age' => $p[7]->reported_age + 12]],
            [8, 'PAT_DUPLICATE_NATIONAL_ID', 'duplicate', ['national_id' => $p[9]->national_id]],
            [10, 'PAT_POSSIBLE_DUPLICATE', 'duplicate', ['name_ar' => $p[11]->name_ar, 'name_en' => $p[11]->name_en, 'name_key' => $p[11]->name_key, 'date_of_birth' => $p[11]->date_of_birth, 'reported_age' => $p[11]->reported_age, 'gender' => $p[11]->gender]],
            [12, 'PAT_INCONSISTENT', 'discrepancy', ['household_size' => 3, 'children_count' => 7]],
        ];
        foreach ($broken as [$n, $rule, $category, $values]) {
            DB::table('patients')->where('id', $p[$n]->id)->update($values);
            $fields = $rule === 'PAT_POSSIBLE_DUPLICATE' ? ['name', 'date_of_birth'] : array_values(array_diff(array_keys($values), $rule === 'PAT_MISSING_DEMOGRAPHICS' ? ['reported_age'] : []));
            $this->issue($rule, $category, 'patient', $p[$n]->id, $p[$n]->id, $fields, $category === 'duplicate' ? [$p[$n + 1]->patient_no] : []);
        }

        $visits = DB::table('visits')->where('status', 'completed')->whereNotIn('patient_id', $p->pluck('id'))->where('visit_date', '>=', $this->today->subDays(200)->toDateString())->orderBy('id')->get()->unique('patient_id')->values();
        foreach ([0, 1, 2] as $n) {
            DB::table('visits')->where('id', $visits[$n]->id)->update(['visit_date' => null]);
            $this->issue('VIS_MISSING_DATE', 'missing', 'visit', $visits[$n]->id, $visits[$n]->patient_id, ['visit_date']);
        }
        foreach ([3, 4] as $n) {
            DB::table('visit_diagnoses')->where('visit_id', $visits[$n]->id)->delete();
            $this->issue('VIS_MISSING_DIAGNOSIS_CODE', 'missing', 'visit', $visits[$n]->id, $visits[$n]->patient_id, ['diagnoses']);
        }

        $labs = DB::table('laboratory_results as l')->join('visits as v', 'v.id', '=', 'l.visit_id')->where('l.status', 'completed')
            ->whereNotNull('v.visit_date')->orderBy('l.id')->select('l.id', 'l.collected_on', 'v.patient_id')->take(3)->get();
        DB::table('laboratory_results')->whereIn('id', [$labs[0]->id, $labs[1]->id])->update(['result_numeric' => null, 'result_text' => null]);
        $this->issue('LAB_MISSING_RESULT', 'missing', 'laboratory_result', $labs[0]->id, $labs[0]->patient_id, ['result']);
        $this->issue('LAB_MISSING_RESULT', 'missing', 'laboratory_result', $labs[1]->id, $labs[1]->patient_id, ['result']);
        DB::table('laboratory_results')->where('id', $labs[2]->id)->update(['result_on' => CarbonImmutable::parse($labs[2]->collected_on)->subDays(5)->toDateString()]);
        $this->issue('LAB_DATE_CONFLICT', 'discrepancy', 'laboratory_result', $labs[2]->id, $labs[2]->patient_id, ['collected_on', 'result_on']);
    }

    /** Two fictional surveys. Answers have no link to a patient. */
    private function surveys(): void
    {
        $scale = [['value' => 'good', 'en' => 'Good', 'ar' => 'جيد'], ['value' => 'fair', 'en' => 'Fair', 'ar' => 'مقبول'], ['value' => 'poor', 'en' => 'Poor', 'ar' => 'ضعيف']];
        $yes = [['value' => 'yes', 'en' => 'Yes', 'ar' => 'نعم'], ['value' => 'partly', 'en' => 'Partly', 'ar' => 'جزئياً'], ['value' => 'no', 'en' => 'No', 'ar' => 'لا']];
        $surveys = [
            ['PSS-1', 'Patient satisfaction survey', 'استبيان رضا المرضى', 'satisfaction', 90, [
                ['code' => 'care', 'en' => 'How was the care you received?', 'ar' => 'كيف كانت الرعاية التي تلقيتها؟', 'options' => $scale],
                ['code' => 'wait', 'en' => 'How was the waiting time?', 'ar' => 'كيف كان وقت الانتظار؟', 'options' => $scale],
                ['code' => 'clear', 'en' => 'Was the treatment explained clearly?', 'ar' => 'هل شُرح لك العلاج بوضوح؟', 'options' => $yes]]],
            ['HNA-1', 'Access to care assessment', 'تقييم الوصول إلى الرعاية', 'assessment', 60, [
                ['code' => 'reach', 'en' => 'Can you reach the facility when you need it?', 'ar' => 'هل تستطيع الوصول إلى المرفق عند الحاجة؟', 'options' => $yes],
                ['code' => 'medicine', 'en' => 'Did you receive the medication that was prescribed?', 'ar' => 'هل حصلت على الدواء الموصوف؟', 'options' => $yes]]],
        ];
        foreach ($surveys as [$code, $en, $ar, $type, $count, $questions]) {
            $id = $this->add('meal_surveys', ['code' => $code, 'title_en' => $en, 'title_ar' => $ar, 'type' => $type, 'questions' => json_encode($questions, JSON_UNESCAPED_UNICODE), 'starts_on' => $this->today->subDays(120)->toDateString()]);
            for ($i = 0; $i < $count; $i++) {
                $this->add('meal_survey_responses', ['meal_survey_id' => $id, 'facility_id' => $this->pick(array_values($this->facilities)), 'responded_on' => $this->today->subDays(mt_rand(0, 119))->toDateString(), 'gender' => $this->pick(['male', 'female']),
                    'age_group' => $this->pick(['15-24', '25-49', '25-49', '50-59', '60+']), 'answers' => json_encode(array_map(fn ($q) => $q['options'][$this->pick([0, 0, 0, 1, 1, 2])]['value'], array_column($questions, null, 'code')))]);
            }
        }
    }

    /** Measurements, triage levels and allergies. Values follow from the record number, so the rest of the demo data stays the same. */
    private function vitals(): void
    {
        foreach (DB::table('visits')->where('status', '!=', 'cancelled')->whereNotNull('visit_date')->orderBy('id')->get() as $v) {
            $n = $v->id * 7919 % 100;
            if ($v->visit_type === 'emergency') {
                DB::table('visits')->where('id', $v->id)->update(['triage' => $n < 15 ? 'red' : ($n < 55 ? 'yellow' : 'green')]);
            }
            if ($n < 80) {
                $this->add('vital_signs', ['visit_id' => $v->id, 'measured_at' => substr($v->visit_date, 0, 10).' '.substr($v->visit_time ?? '09:00', 0, 5).':00', 'temperature' => 36.4 + $n % 25 / 10, 'pulse' => 66 + $n % 40,
                    'respiratory_rate' => 14 + $n % 10, 'systolic' => 100 + $n % 45, 'diastolic' => 62 + $n % 28, 'oxygen_saturation' => 94 + $n % 6, 'notes' => 'Demo values', 'created_by' => $v->provider_id]);
            }
        }
        foreach (DB::table('patients')->whereNull('deleted_at')->orderBy('id')->pluck('id') as $i => $id) {
            if ($i % 12 === 5) {
                $this->add('patient_medical_histories', ['patient_id' => $id, 'type' => 'allergy', 'description' => ['Penicillin (demo)', 'Sulfonamides (demo)', 'Peanuts (demo)'][$i % 3], 'is_current' => true]);
            }
        }
    }

    private function issue(string $rule, string $category, string $type, int $record, int $patient, array $fields, array $others = []): void
    {
        $this->add('data_quality_issues', [
            'issue_no' => $this->number('DQ'), 'patient_id' => $patient, 'record_type' => $type, 'record_id' => $record, 'rule_code' => $rule, 'category' => $category,
            'details' => json_encode(array_filter(['fields' => $fields, 'others' => $others])), 'fingerprint' => sha1("$rule|$type|$record"), 'detected_at' => now(),
            'status' => $this->counters['DQ'] % 4 === 0 ? 'under_review' : 'open',
        ]);
    }

    private function add(string $table, array $row): int
    {
        return DB::table($table)->insertGetId($row + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function number(string $prefix): string
    {
        $this->counters[$prefix] = ($this->counters[$prefix] ?? 0) + 1;

        return sprintf('%s-%06d', $prefix, $this->counters[$prefix]);
    }

    private function pick(array $items): mixed
    {
        return $items[mt_rand(0, count($items) - 1)];
    }
}
