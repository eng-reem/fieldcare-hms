<?php

namespace App\Providers;

use App\Models\DataQualityIssue;
use App\Models\FollowUp;
use App\Models\LaboratoryResult;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\Referral;
use App\Models\Visit;
use App\Models\VitalSign;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();
        // A patient outside the user's reach answers 404, like one that does not exist.
        Route::bind('patient', function ($no) {
            if ($patient = Patient::visibleTo(auth()->user())->where('patient_no', $no)->first()) {
                return $patient;
            }
            // The number of a merged record leads to the one that was kept.
            $kept = Patient::visibleTo(auth()->user())->whereHas('mergedRecords', fn ($q) => $q->where('patient_no', $no))->first() ?? abort(404);
            throw new HttpResponseException(redirect()->route('patients.show', $kept)->with('success', __('ui.merged', ['old' => $no, 'no' => $kept->patient_no])));
        });
        Route::bind('visit', fn ($no) => Visit::reachableBy(auth()->user())->where('visit_no', $no)->firstOrFail());
        Route::bind('vital', fn ($id) => VitalSign::whereIn('visit_id', Visit::reachableBy(auth()->user())->select('id'))->findOrFail($id));
        Route::bind('prescription', fn ($id) => Prescription::whereIn('visit_id', Visit::reachableBy(auth()->user())->select('id'))->findOrFail($id));
        Route::bind('referral', fn ($no) => Referral::visibleTo(auth()->user())->where('referral_no', $no)->firstOrFail());
        Route::bind('followUp', fn ($id) => FollowUp::whereIn('patient_id', Patient::visibleTo(auth()->user())->select('patients.id'))->findOrFail($id));
        Route::bind('issue', fn ($no) => DataQualityIssue::atFacility(auth()->user()->facilityLimit())->where('issue_no', $no)->firstOrFail());
        Route::bind('result', fn ($id) => LaboratoryResult::visibleTo(auth()->user())->whereIn('visit_id', Visit::reachableBy(auth()->user())->select('id'))->findOrFail($id));
    }
}
