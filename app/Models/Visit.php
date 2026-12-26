<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Visit extends Model
{
    use Audited, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = ['visit_date' => 'date', 'follow_up_date' => 'date'];

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $limit = $user->facilityLimit();
        $query->when($limit !== null, fn ($q) => $q->where('visits.facility_id', $limit));
    }

    public function getRouteKeyName(): string
    {
        return 'visit_no';
    }

    /** Visits of every patient the user may open, at any facility. Reading only: see editableBy. */
    public function scopeReachableBy(Builder $query, User $user): void
    {
        $query->whereIn('patient_id', Patient::withTrashed()->visibleTo($user)->select('patients.id'));
    }

    /** A visit is changed only by the facility where it took place. */
    public function editableBy(User $user): bool
    {
        return $user->can('visits.manage') && in_array($user->facilityLimit(), [null, $this->facility_id], true);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function diagnoses(): HasMany
    {
        return $this->hasMany(VisitDiagnosis::class)->orderByDesc('is_primary')->orderBy('id');
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class);
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    public function vitalSigns(): HasMany
    {
        return $this->hasMany(VitalSign::class)->orderBy('measured_at');
    }

    public function laboratoryResults(): HasMany
    {
        return $this->hasMany(LaboratoryResult::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }
}
