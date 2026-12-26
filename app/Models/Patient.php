<?php

namespace App\Models;

use App\Support\ArabicName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    use Audited, BilingualName, SoftDeletes;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(function (Patient $p) {
            $p->name_key = $p->nameKey();
            $p->created_by ??= auth()->id();
            $p->updated_by = auth()->id() ?? $p->updated_by;
        });
    }

    public function getRouteKeyName(): string
    {
        return 'patient_no';
    }

    public function nameKey(): string
    {
        return ArabicName::normalise($this->name_ar ?: $this->name_en);
    }

    /** Patient ID, MRN or National ID in full, or any part of the name in either language. */
    public function scopeSearch(Builder $query, ?string $text): void
    {
        $like = fn (string $s) => '%'.addcslashes($s, '%_\\').'%';
        $query->when($text, fn ($q) => $q->where(fn ($q) => $q->whereIn('patient_no', [$text, strtoupper($text)])
            ->orWhereIn('mrn', [$text, strtoupper($text)])->orWhere('national_id', $text)
            // The old numbers of a merged record find the one that was kept.
            ->orWhereHas('mergedRecords', fn ($m) => $m->whereIn('patient_no', [$text, strtoupper($text)])->orWhereIn('mrn', [$text, strtoupper($text)])->orWhere('national_id', $text))
            ->orWhere('name_en', 'like', $like($text))
            ->when(ArabicName::normalise($text), fn ($q, $key) => $q->orWhere('name_key', 'like', $like($key)))));
    }

    /** Same definition as the dashboard: a mandatory field is missing. */
    public function scopeIncomplete(Builder $query): void
    {
        $query->where(fn ($q) => $q->where(fn ($n) => $n->whereNull('name_ar')->whereNull('name_en'))
            ->orWhereNull('date_of_birth')->orWhereNull('gender')->orWhereNull('governorate')->orWhereNull('mrn'));
    }

    /** @return list<string> */
    public function missingFields(): array
    {
        return array_values(array_filter(['date_of_birth', 'gender', 'governorate', 'mrn'], fn ($f) => $this->$f === null));
    }

    /** Completed years today; null when the date of birth is missing or impossible. */
    public function getAgeAttribute(): ?int
    {
        $age = $this->date_of_birth && $this->date_of_birth->isPast() ? (int) $this->date_of_birth->diffInYears(today()) : null;

        return $age !== null && $age <= 120 ? $age : null;
    }

    protected $casts = ['date_of_birth' => 'date', 'registration_date' => 'date'];

    /** Patients registered at the user's facility, treated or referred there, or opened with their identifiers in this session. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $limit = $user->facilityLimit();
        $query->when($limit !== null, fn ($q) => $q->where(fn ($q) => $q->where('patients.facility_id', $limit)
            ->orWhereHas('visits', fn ($v) => $v->where('facility_id', $limit))->orWhereHas('mergedRecords', fn ($m) => $m->where('facility_id', $limit))->orWhereHas('referrals', fn ($r) => $r->where('to_facility_id', $limit)->where('status', '!=', 'cancelled'))->orWhereIn('patients.id', $user->openedPatients())));
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    /** Archived duplicates that were joined to this record. */
    public function mergedRecords(): HasMany
    {
        return $this->hasMany(self::class, 'merged_into_id')->onlyTrashed();
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function histories(): HasMany
    {
        return $this->medicalHistories();
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class);
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    public function medicalHistories(): HasMany
    {
        return $this->hasMany(MedicalHistory::class);
    }
}
