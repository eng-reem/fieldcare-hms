<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LaboratoryController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PatientMergeController;
use App\Http\Controllers\QualityController;
use App\Http\Controllers\ReferenceController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VisitController;
use App\Http\Controllers\VitalSignController;
use App\Services\Importer;
use App\Services\ReportStats;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::post('locale', [SessionController::class, 'locale'])->name('locale');

Route::middleware('guest')->group(function () {
    Route::view('login', 'login')->name('login');
    Route::post('login', [SessionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [SessionController::class, 'destroy'])->name('logout');
    Route::view('password', 'password')->name('password');
    Route::put('password', [SessionController::class, 'password'])->middleware('throttle:10,1,password')->name('password.update');
    Route::get('dashboard', DashboardController::class)->middleware('can:dashboard.view')->name('dashboard');

    Route::controller(PatientController::class)->prefix('patients')->group(function () {
        Route::middleware('can:patients.manage')->group(function () {
            Route::get('create', 'create')->name('patients.create');
            Route::post('/', 'store')->name('patients.store');
            Route::get('{patient}/edit', 'edit')->name('patients.edit');
            Route::put('{patient}', 'update')->name('patients.update');
        });
        Route::middleware('can:patients.view')->group(function () {
            Route::get('/', 'index')->name('patients');
            Route::get('export', 'export')->middleware(['can:exports.identifiable', 'throttle:10,1,lists'])->name('patients.export');
            Route::get('open', 'openForm')->name('patients.open');
            Route::post('open', 'open')->name('patients.open.store');
            Route::get('{patient}', 'show')->name('patients.show');
            Route::get('{patient}/summary', 'summary')->middleware(['can:visits.view', 'throttle:30,1,papers'])->name('patients.summary');
        });
        Route::middleware('can:visits.manage')->scopeBindings()->group(function () {
            Route::get('{patient}/history/create', 'historyForm')->name('patients.history.create');
            Route::post('{patient}/history', 'historySave')->name('patients.history.store');
            Route::get('{patient}/history/{history}/edit', 'historyForm')->name('patients.history.edit');
            Route::put('{patient}/history/{history}', 'historySave')->name('patients.history.update');
        });
    });

    Route::controller(PatientMergeController::class)->prefix('patients/{patient}/merge')->middleware('can:patients.merge')->group(function () {
        Route::get('/', 'form')->name('patients.merge');
        Route::post('/', 'store')->name('patients.merge.store');
    });

    Route::controller(VisitController::class)->group(function () {
        Route::middleware('can:visits.manage')->group(function () {
            Route::get('patients/{patient}/visits/create', 'create')->name('visits.create');
            Route::post('patients/{patient}/visits', 'store')->name('visits.store');
            Route::get('visits/{visit}/edit', 'edit')->name('visits.edit');
            Route::put('visits/{visit}', 'update')->name('visits.update');
            Route::get('visits/{visit}/prescriptions/create', 'prescriptionForm')->name('visits.prescriptions.create');
            Route::post('visits/{visit}/prescriptions', 'prescriptionSave')->name('visits.prescriptions.store');
            Route::get('visits/{visit}/prescriptions/{prescription}/edit', 'prescriptionForm')->name('visits.prescriptions.edit');
            Route::put('visits/{visit}/prescriptions/{prescription}', 'prescriptionSave')->name('visits.prescriptions.update');
            Route::delete('visits/{visit}/prescriptions/{prescription}', 'prescriptionArchive')->name('visits.prescriptions.archive');
        });
        Route::middleware('can:visits.view')->group(function () {
            Route::get('visits', 'index')->name('visits');
            Route::get('visits/export', 'export')->middleware(['can:exports.identifiable', 'throttle:10,1,lists'])->name('visits.export');
            Route::get('visits/{visit}', 'show')->name('visits.show');
        });
    });

    Route::controller(VitalSignController::class)->prefix('visits/{visit}/vital-signs')->middleware('can:visits.manage')->group(function () {
        Route::get('create', 'form')->name('visits.vitals.create');
        Route::post('/', 'save')->name('visits.vitals.store');
        Route::get('{vital}/edit', 'form')->name('visits.vitals.edit');
        Route::put('{vital}', 'save')->name('visits.vitals.update');
        Route::delete('{vital}', 'archive')->name('visits.vitals.archive');
    });

    Route::controller(LaboratoryController::class)->group(function () {
        Route::get('laboratory', 'index')->middleware('can:laboratory.view')->name('laboratory');
        Route::get('laboratory/export', 'export')->middleware(['can:laboratory.view', 'can:exports.identifiable', 'throttle:10,1,lists'])->name('laboratory.export');
        Route::middleware('can:laboratory.manage')->group(function () {
            Route::get('visits/{visit}/laboratory/create', 'form')->name('laboratory.create');
            Route::post('visits/{visit}/laboratory', 'save')->name('laboratory.store');
            Route::get('visits/{visit}/laboratory/{result}/edit', 'form')->name('laboratory.edit');
            Route::put('visits/{visit}/laboratory/{result}', 'save')->name('laboratory.update');
        });
    });

    Route::controller(ReferralController::class)->group(function () {
        Route::middleware('can:referrals.manage')->group(function () {
            Route::get('visits/{visit}/referrals/create', 'create')->name('referrals.create');
            Route::post('visits/{visit}/referrals', 'store')->name('referrals.store');
            Route::get('referrals/{referral}/edit', 'edit')->name('referrals.edit');
            Route::put('referrals/{referral}', 'update')->name('referrals.update');
            Route::put('referrals/{referral}/status', 'status')->name('referrals.status');
            Route::get('follow-ups/{followUp}/edit', 'followUpForm')->name('referrals.follow-ups.edit');
            Route::put('follow-ups/{followUp}', 'followUpSave')->name('referrals.follow-ups.update');
        });
        Route::middleware('can:referrals.view')->group(function () {
            Route::get('referrals', 'index')->name('referrals');
            Route::get('follow-ups', 'followUps')->name('referrals.follow-ups');
            Route::get('referrals/{referral}', 'show')->name('referrals.show');
            Route::get('referrals/{referral}/letter', 'letter')->middleware('throttle:30,1,papers')->name('referrals.letter');
        });
    });

    Route::controller(QualityController::class)->prefix('quality')->middleware('can:quality.view')->group(function () {
        Route::get('/', 'index')->name('quality');
        Route::post('run', 'run')->middleware('can:quality.manage')->name('quality.run');
        Route::get('{issue}', 'show')->name('quality.show');
        Route::put('{issue}', 'update')->name('quality.update');
    });

    Route::controller(ReportController::class)->prefix('reports')->middleware('can:reports.view')->group(function () {
        Route::middleware('can:surveys.manage')->group(function () {
            Route::get('surveys/{survey}', 'surveyForm')->whereNumber('survey')->name('reports.survey');
            Route::post('surveys/{survey}', 'surveySave')->whereNumber('survey')->name('reports.survey.store');
        });
        Route::get('{report}/excel', 'excel')->whereIn('report', ReportStats::TYPES)->middleware('throttle:20,1,reports')->name('reports.excel');
        Route::get('{report}/pdf', 'pdf')->whereIn('report', ReportStats::TYPES)->middleware('throttle:20,1,reports')->name('reports.pdf');
        Route::get('{report?}', 'show')->whereIn('report', ReportStats::TYPES)->name('reports');
    });

    Route::controller(ImportController::class)->prefix('imports')->middleware('can:imports.manage')->group(function () {
        Route::get('/', 'index')->name('imports');
        Route::get('template/{type}', 'template')->whereIn('type', Importer::TYPES)->name('imports.template');
        Route::post('/', 'store')->middleware('throttle:20,1,imports')->name('imports.store');
        Route::get('{batch}', 'show')->whereNumber('batch')->name('imports.show');
        Route::post('{batch}/confirm', 'confirm')->whereNumber('batch')->name('imports.confirm');
        Route::delete('{batch}', 'discard')->whereNumber('batch')->name('imports.discard');
        Route::get('{batch}/rejected', 'rejected')->whereNumber('batch')->name('imports.rejected');
    });
    Route::get('audit', AuditController::class)->middleware('can:audit.view')->name('audit');

    // Reference lists: diagnoses with ICD-10 codes, and medications.
    Route::controller(ReferenceController::class)->group(function () {
        foreach (['diagnoses' => 'diagnosis', 'medications' => 'medication'] as $list => $item) {
            Route::get($list, $list)->middleware('can:diagnoses.view')->name($list);
            Route::middleware('can:diagnoses.manage')->group(function () use ($list, $item) {
                Route::get("$list/create", "{$item}Form")->name("$list.create");
                Route::post($list, "{$item}Save")->name("$list.store");
                Route::get("$list/{{$item}}/edit", "{$item}Form")->name("$list.edit");
                Route::put("$list/{{$item}}", "{$item}Save")->name("$list.update");
            });
        }
    });

    Route::controller(SettingsController::class)->prefix('settings')->name('settings')->middleware('can:settings.manage')->scopeBindings()->group(function () {
        Route::get('/', 'index');
        foreach (['facilities' => ['facilities', 'facility'], 'departments' => ['facilities/{facility}/departments', 'department'], 'tests' => ['tests', 'test']] as $list => [$path, $item]) {
            Route::get("$path/create", "{$item}Form")->name(".$list.create");
            Route::post($path, "{$item}Save")->name(".$list.store");
            Route::get("$path/{{$item}}/edit", "{$item}Form")->name(".$list.edit");
            Route::put("$path/{{$item}}", "{$item}Save")->name(".$list.update");
        }
    });

    Route::controller(UserController::class)->prefix('users')->middleware('can:users.manage')->group(function () {
        Route::get('/', 'index')->name('users');
        Route::get('create', 'create')->name('users.create');
        Route::post('/', 'store')->name('users.store');
        Route::get('{user}/edit', 'edit')->name('users.edit');
        Route::put('{user}', 'update')->name('users.update');
    });
});

// Inside the web group, so that an unknown address also gets the reader's language.
Route::fallback(fn () => abort(404));
