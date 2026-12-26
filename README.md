# FieldCare HMS

**Field Hospital Management & Medical Data System**, in Arabic (right to left) and English.

A Laravel application for registering patients, recording visits as clinicians documented them, checking data quality, and producing reports for medical and MEAL teams.

> Portfolio project. HopeMed International, its three facilities, its staff and every patient are fictional. Do not enter real patient data.

![Dashboard](docs/screenshots/dashboard.jpg)

## The problem

Field hospitals often record care on paper and in separate spreadsheets. The same person is registered twice, dates and codes are missing, and nobody can say who changed a record. FieldCare HMS keeps one record for each patient across all facilities, shows what is missing, and keeps every correction traceable.

It records decisions made by clinicians. It never suggests a diagnosis, a medication or a treatment.

## Features

| Area | What it does |
|---|---|
| Patients | Registration with a duplicate check across all facilities, search by Patient ID, MRN, National ID or name, medical history, visit timeline |
| Visits | Triage level, vital signs, several diagnoses for each visit, prescriptions, laboratory tests, outcome, follow-up date |
| Allergies | Shown at the top of the patient, the visit and the prescription form. The system does not compare them with the medications |
| Duplicate records | Two records of one person are compared side by side and joined by an authorised person. The old number keeps working |
| Printed papers | Patient summary and referral letter as PDF, in either language, without sensitive tests |
| Reference lists | Diagnoses with ICD-10 codes, medications. A code that is in use cannot be changed |
| Laboratory | Numeric and text results, results such as `<20`, sensitive tests hidden without permission |
| Referrals and follow-up | Between departments or facilities, with tracked statuses. The receiving facility gets access to the patient |
| Data quality | 14 checks, assignment, verification against the source document, resolution |
| Reports | Patients, medical activity, laboratory, data quality, MEAL. On screen, print, PDF and Excel, each with its formula |
| Excel | Templates, row-by-row check before anything is saved, a file of rejected rows, filtered exports |
| Settings | Facilities, departments and laboratory tests. Each user can change their own password |
| Backup | A compressed copy every night, and a command that puts it back |
| Audit log | Who changed what, the old and new values, the reason, and every export or access from another facility |

## Screenshots

| | |
|---|---|
| ![Visit with triage level, allergy notice and vital signs](docs/screenshots/visit.jpg) Visit: triage level, allergy notice, vital signs | ![Patient timeline](docs/screenshots/patient.jpg) Patient timeline |
| ![Joining duplicate records](docs/screenshots/merge.jpg) Joining duplicate records | ![Data quality](docs/screenshots/quality.jpg) Data quality |
| ![Medical activity report](docs/screenshots/report.jpg) Medical activity report | ![Excel import](docs/screenshots/import.jpg) Excel import |
| ![Settings](docs/screenshots/settings.jpg) Settings | ![Audit log](docs/screenshots/audit.jpg) Audit log |

<img src="docs/screenshots/letter.jpg" width="420" alt="Referral letter as PDF">

Referral letter, printed as PDF

## Technology

Laravel 12, PHP 8.2, MySQL 8 or MariaDB 10.4, Bootstrap 5.3 (LTR and RTL), Chart.js 4, Laravel Excel, mPDF, spatie/laravel-permission, Pest. All page assets are in `public/`, so there is no Node build and the system works on a local network without internet.

## Installation

Needs PHP 8.2 or later with `gd`, `zip`, `mbstring`, `intl` and `pdo_mysql`, Composer, and MySQL or MariaDB.

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Create an empty database named `fieldcare_hms`, set its user and password in `.env`, then:

```bash
php artisan migrate --seed
php artisan serve --port=8020
```

Open http://localhost:8020. To start again with fresh demo data, run `php artisan migrate:fresh --seed`; this deletes everything in the database.

The scheduler makes a backup and runs the quality checks every night, and removes uploaded files that were not confirmed. On a server, run `php artisan schedule:run` every minute. To run the checks by hand: `php artisan quality:check`.

### Backup and restore

```bash
php artisan backup:run
php artisan backup:restore FILE --database=another_empty_database
```

The first command saves a compressed copy in `storage/app/private/backups` and keeps the last 14. The second one, with `--database`, tries a backup without touching the live data; without it, it saves the current data and then replaces it. Set `MYSQL_BIN_PATH` in `.env` if `mysqldump` is not in the PATH, and `BACKUP_PATH` to keep the files on another disk. The files are not encrypted, so keep them on an encrypted disk.

### Demo accounts

The password of every demo account is the `DEMO_PASSWORD` constant in [DatabaseSeeder.php](database/seeders/DatabaseSeeder.php). Demo accounts are not created when `APP_ENV=production`.

| Role | Account | Sees |
|---|---|---|
| Administrator | `admin@fieldcare.example` | Everything |
| Data Entry Operator | `operator.north@fieldcare.example` | North Gaza: patients, visits, imports, issues assigned to them |
| Data Entry Officer | `officer.city@fieldcare.example` | Gaza City: the same, plus closing issues, joining duplicates, reference lists, exports, audit log |
| Medical Staff | `medical.north@fieldcare.example` | North Gaza: clinical records, including sensitive tests |
| MEAL Officer | `meal@fieldcare.example` | Totals and surveys of all facilities, without patient identities |

## Access and confidentiality

- Staff see patients who are registered, treated or referred at their facility. They can open another patient with the Patient ID and a second identifier (National ID or date of birth). This is logged and ends at sign-out.
- A visit can be changed only by the facility where it took place.
- Medical records are archived, not deleted. Audit entries cannot be changed or deleted through the application.
- The full permission table is in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md#4-roles-and-permissions).

## Data quality

The checks only report problems. A person corrects the record from the source document, and an issue cannot be marked as resolved while its problem is still there. The exception is a possible duplicate patient, where the reviewer decides.

The [14 rules](docs/ARCHITECTURE.md#6-data-quality-rules) cover missing demographics, MRN, visit dates, diagnosis codes and laboratory results; invalid birth dates; ages that do not match; duplicate patients; and conflicting dates. The [indicator formulas](docs/ARCHITECTURE.md#7-indicator-definitions) are documented and also printed under each report table.

## Database

[Entity relationship diagram](docs/ARCHITECTURE.md#2-entity-relationship-diagram) and [table descriptions](docs/ARCHITECTURE.md#3-database-schema).

## Tests

```bash
php vendor/bin/pest
```

The tests use an in-memory SQLite database and never touch the demo data. They cover permissions for each role, duplicate detection, validation, the audit log, each quality rule, report figures compared with a separate count, imports, vital signs, joining records and printed papers.

## Limits

- The ICD-10 and medication lists are small samples. Load the official lists before any real use.
- There is no two-factor sign-in and no offline entry.
- Joining two records has no undo button. The audit log keeps where every visit came from.
- A real deployment needs HTTPS, `APP_ENV=production`, `APP_DEBUG=false`, a database user with limited rights, and a security review.
