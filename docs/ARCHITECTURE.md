# FieldCare HMS: architecture and database design

Status: all eight phases are built. Staff reach patients who are registered, treated or referred at their facility, unless their role works organisation-wide (Administrator, MEAL Officer). Another patient can be opened with the Patient ID and a second identifier; this is logged and ends at sign-out.

FieldCare HMS records what clinicians have documented. It never suggests a diagnosis, a medication or a treatment. All demo data will be fictional.

## 1. System architecture

A server-rendered Laravel application. There is no separate front-end build: Bootstrap, its icons, Chart.js and the Arabic font are served from `public/`, so the system works without internet access.

```mermaid
flowchart TD
    B["Browser: Blade, Bootstrap 5 (LTR / RTL), Chart.js"] --> M["Middleware: sign-in, active account, language, security headers"]
    M --> C["Controllers"]
    C --> R["Form Requests: validation and permission"]
    C --> S["Services: patients, visits, data quality, indicators, import"]
    S --> E["Eloquent models"]
    E --> A["Audit observer"]
    E --> D[("MySQL")]
    A --> D
    S --> X["Excel and PDF exports"]
```

| Layer | Location | Responsibility |
|---|---|---|
| Screens | `resources/views` | Blade layouts and reusable components (field, table, filter bar, status badge, stat card) |
| Input | `app/Http/Requests` | Validation rules and the permission for each action |
| Logic | `app/Services` | Number generation, duplicate checks, quality checks, indicators, import |
| Data | `app/Models` | Relationships, soft deletes, audit observer |
| Text | `lang/en`, `lang/ar` | Every label, message and status in both languages |

### Technology

| Need | Choice |
|---|---|
| Framework | Laravel 12, PHP 8.2 |
| Database | MySQL (the local XAMPP server is MariaDB 10.4, so the schema avoids MySQL 8-only features) |
| Interface | Bootstrap 5.3 with its official RTL stylesheet |
| Charts | Chart.js 4 |
| Tables | Server-side search, sort and pagination, used in place of DataTables. Patient lists are never sent to the browser in full |
| Excel | Laravel Excel 3.1 |
| PDF | mPDF, added in Phase 6. It joins Arabic letters and lays out RTL text |
| Roles | spatie/laravel-permission |
| Tests | Pest |

### Design decisions

| # | Decision | Reason |
|---|---|---|
| 1 | Age is calculated from date of birth and never stored. The age written on the paper form is kept separately as `reported_age` | Allows the "age does not match date of birth" check |
| 2 | National ID is indexed but not unique in the database. The registration form and the import block duplicates | Existing duplicates must be stored to be reviewed; a unique index would hide the problem |
| 3 | MRN is unique but may be empty | "Missing MRN" is a required quality check |
| 4 | `visit_date` may be empty in the database, though the form requires it | Incomplete paper records can be imported and flagged instead of being lost |
| 5 | Foreign keys make a visit without a patient impossible. The check therefore looks for visits of archived patients, and for import rows with an unknown MRN | Matches what can really happen |
| 6 | Statuses are stored as English codes and translated on screen | Data does not depend on the interface language |
| 7 | HIV and hepatitis viral load tests are marked sensitive and need an extra permission | Least privilege |
| 8 | Quality checks only create issues. They never change a medical record | Required by the specification |
| 9 | Medical records are archived (soft delete), never removed | Preserves history |

## 2. Entity relationship diagram

```mermaid
erDiagram
    FACILITIES ||--o{ DEPARTMENTS : has
    FACILITIES ||--o{ USERS : employs
    FACILITIES ||--o{ PATIENTS : registers
    PATIENTS ||--o{ PATIENT_MEDICAL_HISTORIES : has
    PATIENTS ||--o{ VISITS : makes
    FACILITIES ||--o{ VISITS : receives
    DEPARTMENTS ||--o{ VISITS : handles
    USERS ||--o{ VISITS : provides
    VISITS ||--o{ VISIT_DIAGNOSES : records
    DIAGNOSES ||--o{ VISIT_DIAGNOSES : used_in
    ICD10_CODES ||--o{ DIAGNOSES : codes
    VISITS ||--o{ VITAL_SIGNS : has
    PATIENTS |o--o{ PATIENTS : merged_into
    VISITS ||--o{ PRESCRIPTIONS : has
    PRESCRIPTIONS ||--|{ PRESCRIPTION_ITEMS : contains
    MEDICATIONS ||--o{ PRESCRIPTION_ITEMS : used_in
    VISITS ||--o{ LABORATORY_RESULTS : has
    LABORATORY_TESTS ||--o{ LABORATORY_RESULTS : defines
    PATIENTS ||--o{ REFERRALS : has
    VISITS ||--o{ REFERRALS : starts
    PATIENTS ||--o{ FOLLOW_UPS : has
    VISITS ||--o{ FOLLOW_UPS : schedules
    PATIENTS ||--o{ DATA_QUALITY_ISSUES : concerns
    USERS ||--o{ DATA_QUALITY_ISSUES : assigned
    USERS ||--o{ AUDIT_LOGS : performs
    USERS ||--o{ IMPORT_BATCHES : uploads
    IMPORT_BATCHES ||--o{ IMPORT_ERRORS : reports
    MEAL_SURVEYS ||--o{ MEAL_SURVEY_RESPONSES : collects
    FACILITIES ||--o{ MEAL_SURVEY_RESPONSES : source_of
```

## 3. Database schema

Every table has `id`, `created_at` and `updated_at` unless noted. **FK** = foreign key, **UQ** = unique, **IX** = indexed, **?** = may be empty, **SD** = soft delete. Clinical tables also have `created_by` and `updated_by` (FK users).

### Access and reference data

| Table | Columns |
|---|---|
| `users` | name, email UQ, password (hashed), locale?, is_active, facility_id FK? |
| `roles`, `permissions` and pivots | Provided by spatie/laravel-permission |
| `facilities` | code UQ, name_en, name_ar, type (field_hospital, medical_center, clinic), governorate, is_active |
| `departments` | facility_id FK, code, name_en, name_ar, is_active; UQ (facility_id, code) |
| `icd10_codes` | code UQ, title_en, title_ar?, chapter |
| `diagnoses` | name_en IX, name_ar?, icd10_code_id FK?, category, is_active, SD |
| `medications` | name_en IX, name_ar?, code? UQ, form?, strength?, is_active |
| `laboratory_tests` | code UQ, name_en, name_ar, category, result_type (numeric, text), unit?, reference_range?, is_sensitive, is_active |

### Patients

| Table | Columns |
|---|---|
| `patients` | patient_no UQ, mrn? UQ, name_ar? IX, name_en? IX, name_key IX (normalised for matching), national_id? IX, date_of_birth?, reported_age?, gender?, nationality?, marital_status?, governorate? IX, city?, area?, address?, phone?, household_size?, children_count?, registration_date IX, facility_id FK, merged_into_id FK patients?, status (active, inactive, deceased), notes?, SD |
| `patient_medical_histories` | patient_id FK, type (chronic_condition, allergy, surgery, family_history, medication, other), description, onset_date?, is_current, SD |

### Clinical records

| Table | Columns |
|---|---|
| `visits` | visit_no UQ, patient_id FK, visit_date? IX, visit_time?, facility_id FK, department_id FK, visit_type (new, follow_up, emergency), triage? (red, yellow, green), provider_id FK users?, provider_name?, status (open, completed, cancelled), chief_complaint?, symptoms?, clinical_notes?, treatment_outcome?, follow_up_date?, SD |
| `vital_signs` | visit_id FK, measured_at, temperature?, pulse?, respiratory_rate?, systolic?, diastolic?, oxygen_saturation?, weight?, height?, notes?, SD |
| `visit_diagnoses` | visit_id FK, diagnosis_id FK?, documented_text?, is_primary; UQ (visit_id, diagnosis_id) |
| `prescriptions` | prescription_no UQ, visit_id FK, prescribed_on, clinician_id FK users?, clinician_name?, notes?, SD |
| `prescription_items` | prescription_id FK, medication_id FK, dosage, frequency, route, duration, quantity?, notes? |
| `laboratory_results` | visit_id FK, laboratory_test_id FK, collected_on?, result_on?, result_operator? (`<`, `>`), result_numeric?, result_text?, unit?, reference_range?, status IX (pending, completed, cancelled), facility_id FK?, notes?, SD |
| `referrals` | referral_no UQ, patient_id FK, visit_id FK, referred_on, from_facility_id FK, to_facility_id FK, from_department_id FK?, to_department_id FK?, reason, status IX (pending, accepted, completed, cancelled), follow_up_date?, outcome?, notes?, SD |
| `follow_ups` | patient_id FK, visit_id FK, due_on IX, completed_visit_id FK?, status (scheduled, attended, missed, cancelled), notes?, SD |

Prescriptions and laboratory results reach the patient through the visit, so the patient is not stored twice. The patient's number still appears on every screen and export. Referrals and follow-ups do store the patient; saving one checks that the visit belongs to the same patient.

### Quality, audit, import and MEAL

| Table | Columns |
|---|---|
| `data_quality_issues` | issue_no UQ, patient_id FK?, record_type, record_id, rule_code IX, category (missing, discrepancy, duplicate), details (JSON), fingerprint UQ, detected_at, status IX (open, under_review, resolved, cannot_be_verified), assigned_to FK users?, resolution_notes?, source_document?, resolved_by FK users?, resolved_at? |
| `audit_logs` | user_id FK?, action, record_type, record_id, old_values (JSON)?, new_values (JSON)?, reason?, ip?, created_at. No update or delete route exists |
| `import_batches` | type (patients, visits, laboratory), file_name, user_id FK, status, total_rows, imported_rows, failed_rows, duplicate_rows |
| `import_errors` | import_batch_id FK, row_number, column?, error_code, message_params (JSON)?, row_data (JSON) |
| `meal_surveys` | code UQ, title_en, title_ar, type, questions (JSON), starts_on, ends_on?, is_active |
| `meal_survey_responses` | meal_survey_id FK, facility_id FK, responded_on, gender?, age_group?, answers (JSON). No patient link, so responses stay anonymous |

`fingerprint` combines the rule and the record, so running the checks again does not create the same issue twice.

## 4. Roles and permissions

V = view, E = create and edit, – = no access.

| Area | Administrator | Data Entry Operator | Data Entry Officer | Medical Staff | MEAL Officer |
|---|---|---|---|---|---|
| Patients (identifiable) | V E | V E | V E | V | – |
| Visits | V E | V E | V E | V E | – |
| Vital signs and triage on a visit | V E | V E | V E | V E | – |
| Diagnoses, prescriptions on a visit | V E | V E, as documented | V E | V E | – |
| Laboratory results | V E | V E | V E | V E | – |
| Sensitive laboratory results | V E | – | V E | V E | – |
| Referrals and follow-up | V E | V E | V E | V E | – |
| Diagnosis reference list | V E | V | V E | V | V |
| Quality issues | V E | V, work on assigned | V E, assign and close | – | Totals only |
| Dashboard and reports | V | V | V | V | V |
| Survey responses | Yes | – | Yes | – | Yes |
| Identifiable exports | Yes | – | Yes | – | – |
| Excel import | Yes | Yes | Yes | – | – |
| Audit log | V | – | V | – | – |
| Join duplicate patients | Yes | – | Yes, when both are within reach | – | – |
| Users and roles | V E | – | – | – | – |
| Settings: facilities, departments, tests | V E | – | – | – | – |

The dashboard's recent registrations and visits appear only for users who may view patients.

## 5. Main workflows

**Patient registration.** Search first; enter the form; the system checks National ID, then normalised name with date of birth; an exact National ID match is blocked, a similar name asks for confirmation; Patient ID and MRN are generated; the action is audited.

**Visit.** Open the patient; add a visit; enter clinical information as written by the clinician; select diagnoses from the reference list; add prescriptions, laboratory requests, referral or follow-up date; complete the visit.

**Data quality.**

```mermaid
stateDiagram-v2
    [*] --> Open: check finds a problem
    Open --> UnderReview: assigned
    UnderReview --> Resolved: source checked, record corrected by a user
    UnderReview --> CannotBeVerified: no source document
    CannotBeVerified --> UnderReview: new evidence
    Resolved --> [*]
```

Resolving an issue requires a note and the source document that was checked.

**Excel import.** Download the template; upload; every row is validated; a preview shows valid, duplicate and invalid rows; the user confirms; every row is checked again and valid rows are saved. The check applies the rules of the forms. Rejected rows stay in `import_errors` and can be downloaded. Existing records are never overwritten.

## 6. Data quality rules

| Code | Finds |
|---|---|
| `PAT_MISSING_DEMOGRAPHICS` | Patient without gender, date of birth, governorate or a name |
| `PAT_MISSING_MRN` | Patient without an MRN |
| `PAT_INVALID_DOB` | Date of birth in the future, after registration, or more than 120 years ago |
| `PAT_AGE_MISMATCH` | Reported age differs by more than 1 year from the age at registration |
| `PAT_DUPLICATE_NATIONAL_ID` | The same National ID on several patients |
| `PAT_POSSIBLE_DUPLICATE` | The same normalised name and date of birth |
| `PAT_INCONSISTENT` | Children equal or exceed household size; or a visit dated after a patient was marked deceased |
| `VIS_MISSING_DATE` | Visit without a date |
| `VIS_ARCHIVED_PATIENT` | Visit whose patient is archived |
| `VIS_MISSING_DIAGNOSIS_CODE` | Completed visit with no diagnosis, or a diagnosis without an ICD-10 code |
| `VIS_DATE_CONFLICT` | Visit before birth or before registration |
| `LAB_MISSING_RESULT` | Completed test without a result, or pending for more than 7 days |
| `LAB_DATE_CONFLICT` | Result before collection, or collection before the visit |
| `REF_DATE_CONFLICT` | Referral before the visit, or follow-up before the referral |

The deceased check uses the date the status changed in the audit log.

## 7. Indicator definitions

A **valid visit** has a date, is not cancelled and is not archived. Every indicator applies the selected date range, facility and department.

| Indicator | Formula |
|---|---|
| Registered patients | Patients with a registration date in the period |
| New patients today | Patients registered today |
| Patients served | Distinct patients with at least one valid visit in the period |
| New patients served | Patients served whose first valid visit is in the period |
| Returning patients | Patients served minus new patients served |
| Consultations | Valid visits with status completed |
| Visits per patient | Valid visits ÷ patients served |
| Age group | Age on the visit date, or today for registration reports: 0–4, 5–14, 15–24, 25–49, 50–59, 60+, unknown |
| Data completeness % | Filled mandatory fields ÷ expected mandatory fields × 100 |
| Missing data % | 100 − data completeness % |
| Incomplete patient records | Patients with at least one empty mandatory field |
| Resolution rate % | Resolved issues ÷ detected issues × 100 |
| Laboratory completion % | Completed tests ÷ (completed + pending) × 100 |

Mandatory patient fields: Arabic or English name, date of birth, gender, governorate, MRN.

Department filters do not apply to registration counts, because patients register at a facility and not in a department. Reports will say so on screen.

## 8. Development roadmap

| Phase | Delivers | Done when |
|---|---|---|
| 1 | Sign-in, roles, both languages, all tables, layout, dashboard with demo data | Each role signs in and sees only its menu; dashboard works in both languages |
| 2 | Patient registration, search, duplicate check, change history | A duplicate National ID is blocked; changes appear in the history |
| 3 | Visits, diagnoses, prescriptions, laboratory, patient profile and timeline | A full visit can be entered and read back |
| 4 | Referrals and follow-up | Status changes are tracked |
| 5 | Quality checks and verification workflow | Each rule finds its seeded example |
| 6 | Reports, MEAL surveys, PDF and print | Report figures match hand-counted test data |
| 7 | Excel import and export, audit screen | Invalid rows are reported and nothing is overwritten |
| 8 | Full test pass, documentation, screenshots | README is complete and the installation steps work from scratch |
| 9 | Vital signs, triage, allergy notice, joining duplicates, settings, own password, printed papers, backup | A restored backup equals the original; a joined record loses nothing |

## 9. Current environment

Reused from `humanitarian-system`: installed PHP packages, base configuration, users and permission migrations, login rate limiting, language, security-header and inactive-account middleware, Arabic name matching, Arabic validation messages and the Arabic font. None of its aid-distribution code was carried over.

The packages were updated on 26 December 2026, and `composer audit` then reported no known security advisories.
