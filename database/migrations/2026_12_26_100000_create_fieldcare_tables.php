<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Reference data
        Schema::create('facilities', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name_en');
            $t->string('name_ar');
            $t->string('type', 30);
            $t->string('governorate', 40);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::table('users', fn (Blueprint $t) => $t->foreignId('facility_id')->nullable()->constrained());
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('facility_id')->constrained();
            $t->string('code', 20);
            $t->string('name_en');
            $t->string('name_ar');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['facility_id', 'code']);
        });
        Schema::create('icd10_codes', function (Blueprint $t) {
            $t->id();
            $t->string('code', 10)->unique();
            $t->string('title_en');
            $t->string('title_ar')->nullable();
            $t->string('chapter', 10);
            $t->timestamps();
        });
        Schema::create('diagnoses', function (Blueprint $t) {
            $t->id();
            $t->string('name_en')->index();
            $t->string('name_ar')->nullable();
            $t->foreignId('icd10_code_id')->nullable()->constrained('icd10_codes');
            $t->string('category', 60);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('medications', function (Blueprint $t) {
            $t->id();
            $t->string('name_en')->index();
            $t->string('name_ar')->nullable();
            $t->string('code', 30)->nullable()->unique();
            $t->string('form', 40)->nullable();
            $t->string('strength', 40)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('laboratory_tests', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name_en');
            $t->string('name_ar');
            $t->string('category', 40);
            $t->string('result_type', 10);
            $t->string('unit', 30)->nullable();
            $t->string('reference_range', 60)->nullable();
            $t->boolean('is_sensitive')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        // Patients
        Schema::create('patients', function (Blueprint $t) {
            $t->id();
            $t->string('patient_no', 30)->unique();
            $t->string('mrn', 30)->nullable()->unique();
            $t->string('name_ar')->nullable()->index();
            $t->string('name_en')->nullable()->index();
            $t->string('name_key')->nullable()->index();
            // Not unique on purpose: existing duplicates must be stored to be reviewed.
            $t->string('national_id', 20)->nullable()->index();
            $t->date('date_of_birth')->nullable();
            $t->unsignedSmallInteger('reported_age')->nullable();
            $t->string('gender', 10)->nullable()->index();
            $t->string('nationality', 40)->nullable();
            $t->string('marital_status', 20)->nullable();
            $t->string('governorate', 40)->nullable()->index();
            $t->string('city')->nullable();
            $t->string('area')->nullable();
            $t->string('address')->nullable();
            $t->string('phone', 30)->nullable();
            $t->unsignedSmallInteger('household_size')->nullable();
            $t->unsignedSmallInteger('children_count')->nullable();
            $t->date('registration_date')->index();
            $t->foreignId('facility_id')->constrained();
            $t->string('status', 20)->default('active');
            $t->text('notes')->nullable();
            $this->authors($t);
        });
        Schema::create('patient_medical_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->string('type', 30);
            $t->text('description');
            $t->date('onset_date')->nullable();
            $t->boolean('is_current')->default(true);
            $this->authors($t);
        });

        // Clinical records
        Schema::create('visits', function (Blueprint $t) {
            $t->id();
            $t->string('visit_no', 30)->unique();
            $t->foreignId('patient_id')->constrained();
            $t->date('visit_date')->nullable()->index();
            $t->time('visit_time')->nullable();
            $t->foreignId('facility_id')->constrained();
            $t->foreignId('department_id')->constrained();
            $t->string('visit_type', 20);
            $t->foreignId('provider_id')->nullable()->constrained('users');
            $t->string('provider_name')->nullable();
            $t->string('status', 20)->default('open');
            $t->text('chief_complaint')->nullable();
            $t->text('symptoms')->nullable();
            $t->text('clinical_notes')->nullable();
            $t->string('treatment_outcome', 40)->nullable();
            $t->date('follow_up_date')->nullable();
            $this->authors($t);
            $t->index(['patient_id', 'visit_date']);
        });
        Schema::create('visit_diagnoses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('visit_id')->constrained();
            $t->foreignId('diagnosis_id')->nullable()->constrained('diagnoses');
            $t->string('documented_text')->nullable();
            $t->boolean('is_primary')->default(false);
            $t->timestamps();
            $t->unique(['visit_id', 'diagnosis_id']);
        });
        Schema::create('prescriptions', function (Blueprint $t) {
            $t->id();
            $t->string('prescription_no', 30)->unique();
            $t->foreignId('visit_id')->constrained();
            $t->date('prescribed_on');
            $t->foreignId('clinician_id')->nullable()->constrained('users');
            $t->string('clinician_name')->nullable();
            $t->text('notes')->nullable();
            $this->authors($t);
        });
        Schema::create('prescription_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prescription_id')->constrained();
            $t->foreignId('medication_id')->constrained();
            $t->string('dosage', 60);
            $t->string('frequency', 60);
            $t->string('route', 30);
            $t->string('duration', 40);
            $t->unsignedInteger('quantity')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('laboratory_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('visit_id')->constrained();
            $t->foreignId('laboratory_test_id')->constrained();
            $t->date('collected_on')->nullable();
            $t->date('result_on')->nullable();
            $t->string('result_operator', 2)->nullable();
            $t->decimal('result_numeric', 14, 3)->nullable();
            $t->text('result_text')->nullable();
            $t->string('unit', 30)->nullable();
            $t->string('reference_range', 60)->nullable();
            $t->string('status', 20)->default('pending')->index();
            $t->foreignId('facility_id')->nullable()->constrained();
            $t->text('notes')->nullable();
            $this->authors($t);
        });
        Schema::create('referrals', function (Blueprint $t) {
            $t->id();
            $t->string('referral_no', 30)->unique();
            $t->foreignId('patient_id')->constrained();
            $t->foreignId('visit_id')->constrained();
            $t->date('referred_on');
            $t->foreignId('from_facility_id')->constrained('facilities');
            $t->foreignId('to_facility_id')->constrained('facilities');
            $t->foreignId('from_department_id')->nullable()->constrained('departments');
            $t->foreignId('to_department_id')->nullable()->constrained('departments');
            $t->text('reason');
            $t->string('status', 20)->default('pending')->index();
            $t->date('follow_up_date')->nullable();
            $t->text('outcome')->nullable();
            $t->text('notes')->nullable();
            $this->authors($t);
        });
        Schema::create('follow_ups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained();
            $t->foreignId('visit_id')->constrained();
            $t->date('due_on')->index();
            $t->foreignId('completed_visit_id')->nullable()->constrained('visits');
            $t->string('status', 20)->default('scheduled');
            $t->text('notes')->nullable();
            $this->authors($t);
        });

        // Quality, audit, import, MEAL
        Schema::create('data_quality_issues', function (Blueprint $t) {
            $t->id();
            $t->string('issue_no', 30)->unique();
            $t->foreignId('patient_id')->nullable()->constrained();
            $t->string('record_type', 40);
            $t->unsignedBigInteger('record_id');
            $t->string('rule_code', 40)->index();
            $t->string('category', 20);
            $t->json('details')->nullable();
            $t->string('fingerprint', 40)->unique();
            $t->timestamp('detected_at')->nullable();
            $t->string('status', 30)->default('open')->index();
            $t->foreignId('assigned_to')->nullable()->constrained('users');
            $t->text('resolution_notes')->nullable();
            $t->string('source_document')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users');
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
            $t->index(['record_type', 'record_id']);
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('action', 40)->index();
            $t->string('record_type', 40)->nullable();
            $t->unsignedBigInteger('record_id')->nullable();
            $t->json('old_values')->nullable();
            $t->json('new_values')->nullable();
            $t->text('reason')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
            $t->index(['record_type', 'record_id']);
        });
        Schema::create('import_batches', function (Blueprint $t) {
            $t->id();
            $t->string('type', 20);
            $t->string('file_name');
            $t->foreignId('user_id')->constrained();
            $t->string('status', 20);
            $t->unsignedInteger('total_rows')->default(0);
            $t->unsignedInteger('imported_rows')->default(0);
            $t->unsignedInteger('failed_rows')->default(0);
            $t->unsignedInteger('duplicate_rows')->default(0);
            $t->timestamps();
        });
        Schema::create('import_errors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('import_batch_id')->constrained();
            $t->unsignedInteger('row_number');
            $t->string('column', 60)->nullable();
            $t->string('error_code', 60);
            $t->json('message_params')->nullable();
            $t->json('row_data');
            $t->timestamps();
        });
        Schema::create('meal_surveys', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('title_en');
            $t->string('title_ar');
            $t->string('type', 40);
            $t->json('questions');
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('meal_survey_responses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('meal_survey_id')->constrained();
            $t->foreignId('facility_id')->constrained();
            $t->date('responded_on');
            $t->string('gender', 10)->nullable();
            $t->string('age_group', 10)->nullable();
            $t->json('answers');
            $t->timestamps();
        });
    }

    /** Who created and last changed the record, timestamps, and archiving instead of deletion. */
    private function authors(Blueprint $t): void
    {
        $t->foreignId('created_by')->nullable()->constrained('users');
        $t->foreignId('updated_by')->nullable()->constrained('users');
        $t->timestamps();
        $t->softDeletes();
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (['meal_survey_responses', 'meal_surveys', 'import_errors', 'import_batches', 'audit_logs', 'data_quality_issues',
            'follow_ups', 'referrals', 'laboratory_results', 'prescription_items', 'prescriptions', 'visit_diagnoses', 'visits',
            'patient_medical_histories', 'patients', 'laboratory_tests', 'medications', 'diagnoses', 'icd10_codes', 'departments'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('facility_id'));
        Schema::dropIfExists('facilities');
        Schema::enableForeignKeyConstraints();
    }
};
