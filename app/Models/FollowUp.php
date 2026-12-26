<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An appointment that comes from the follow-up date of a visit. */
class FollowUp extends Model
{
    use Audited, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = ['due_on' => 'date'];

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $limit = $user->facilityLimit();
        $query->when($limit !== null, fn ($q) => $q->whereHas('visit', fn ($v) => $v->where('facility_id', $limit)));
    }

    /** Still scheduled although its date has passed. */
    public function getOverdueAttribute(): bool
    {
        return $this->status === 'scheduled' && $this->due_on->lt(today());
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function completedVisit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
