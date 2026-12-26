<?php

// Stored codes; their labels are in lang/*/ui.php.
$all = ['dashboard.view', 'facilities.all', 'patients.view', 'patients.manage', 'visits.view', 'visits.manage', 'laboratory.view', 'laboratory.manage',
    'laboratory.sensitive', 'referrals.view', 'referrals.manage', 'diagnoses.view', 'diagnoses.manage', 'quality.view', 'quality.work',
    'quality.manage', 'reports.view', 'surveys.manage', 'exports.identifiable', 'imports.manage', 'audit.view', 'users.manage', 'patients.merge', 'settings.manage'];

return [
    // Where backups are kept, and the folder of mysqldump and mysql when they are not in the PATH.
    'backup_path' => env('BACKUP_PATH', storage_path('app/private/backups')),
    'mysql_bin' => env('MYSQL_BIN_PATH'),

    'genders' => ['male', 'female'],
    'governorates' => ['north_gaza', 'gaza', 'deir_al_balah', 'khan_younis', 'rafah'],

    'nationalities' => ['palestinian', 'egyptian', 'jordanian', 'syrian', 'other'],
    'marital_statuses' => ['single', 'married', 'widowed', 'divorced'],
    'patient_statuses' => ['active', 'inactive', 'deceased'],

    'visit_types' => ['new', 'follow_up', 'emergency'],
    // The level the triage team gave. The system does not work it out.
    'triage' => ['red', 'yellow', 'green'],
    'visit_status' => ['open', 'completed', 'cancelled'],
    'outcomes' => ['improved', 'recovered', 'unchanged', 'worsened', 'referred', 'died'],
    'facility_types' => ['field_hospital', 'medical_center', 'clinic'],
    'lab_categories' => ['haematology', 'biochemistry', 'virology', 'microbiology', 'serology', 'urinalysis', 'other'],
    'lab_status' => ['pending', 'completed', 'cancelled'],
    'referral_status' => ['pending', 'accepted', 'completed', 'cancelled'],
    'follow_up_status' => ['scheduled', 'attended', 'missed', 'cancelled'],
    'issue_status' => ['open', 'under_review', 'resolved', 'cannot_be_verified'],
    'routes' => ['oral', 'topical', 'inhalation', 'intravenous', 'intramuscular', 'subcutaneous', 'rectal', 'ophthalmic', 'other'],
    'history_types' => ['chronic_condition', 'allergy', 'surgery', 'family_history', 'medication', 'other'],
    'diagnosis_categories' => ['respiratory', 'infectious', 'chronic_disease', 'nutrition', 'maternal_health', 'injury', 'skin', 'mental_health', 'genitourinary', 'other'],

    // Lower and upper age in completed years. Anything else is "unknown".
    'age_groups' => ['0-4' => [0, 4], '5-14' => [5, 14], '15-24' => [15, 24], '25-49' => [25, 49], '50-59' => [50, 59], '60+' => [60, 120]],

    'permissions' => $all,
    'roles' => [
        'administrator' => $all,
        'data_entry_operator' => ['dashboard.view', 'patients.view', 'patients.manage', 'visits.view', 'visits.manage', 'laboratory.view',
            'laboratory.manage', 'referrals.view', 'referrals.manage', 'diagnoses.view', 'quality.view', 'quality.work', 'reports.view', 'imports.manage'],
        'data_entry_officer' => array_values(array_diff($all, ['users.manage', 'facilities.all', 'settings.manage'])),
        'medical_staff' => ['dashboard.view', 'patients.view', 'visits.view', 'visits.manage', 'laboratory.view', 'laboratory.manage',
            'laboratory.sensitive', 'referrals.view', 'referrals.manage', 'diagnoses.view', 'reports.view'],
        'meal_officer' => ['dashboard.view', 'facilities.all', 'diagnoses.view', 'reports.view', 'surveys.manage'],
    ],
];
