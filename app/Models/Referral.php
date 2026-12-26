<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Referral extends Model
{
    use Audited, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = ['referred_on' => 'date', 'follow_up_date' => 'date'];

    public function getRouteKeyName(): string
    {
        return 'referral_no';
    }

    /** Both facilities follow the same referral. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $limit = $user->facilityLimit();
        $query->when($limit !== null, fn ($q) => $q->where(fn ($q) => $q->where('from_facility_id', $limit)->orWhere('to_facility_id', $limit)));
    }

    /** @return list<string> Status changes this user may make. The receiving side accepts and completes; both sides may cancel. */
    public function nextStatuses(User $user): array
    {
        $limit = $user->facilityLimit();
        if (! $user->can('referrals.manage') || ! in_array($limit, [null, $this->from_facility_id, $this->to_facility_id], true)) {
            return [];
        }
        $receives = in_array($limit, [null, $this->to_facility_id], true);

        return match ($this->status) {
            'pending' => $receives ? ['accepted', 'cancelled'] : ['cancelled'],
            'accepted' => $receives ? ['completed', 'cancelled'] : ['cancelled'],
            default => [],
        };
    }

    /** Details are corrected by the referring facility, before the referral is accepted. */
    public function editableBy(User $user): bool
    {
        return $this->status === 'pending' && $user->can('referrals.manage') && in_array($user->facilityLimit(), [null, $this->from_facility_id], true);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function fromFacility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function toFacility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function fromDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function toDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
