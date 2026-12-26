<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataQualityIssue extends Model
{
    use Audited;

    public const WAITING = ['open', 'under_review'];

    protected $guarded = ['id'];

    protected $casts = ['details' => 'array', 'detected_at' => 'datetime', 'resolved_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'issue_no';
    }

    /** Issues belong to the facility that can correct the record. */
    public function scopeAtFacility(Builder $query, ?int $facility): void
    {
        if ($facility === null) {
            return;
        }
        $visits = Visit::withTrashed()->where('facility_id', $facility)->select('id');
        $query->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('record_type', 'patient')->whereIn('record_id', Patient::withTrashed()->where('facility_id', $facility)->select('id')))
            ->orWhere(fn ($q) => $q->where('record_type', 'visit')->whereIn('record_id', $visits))
            ->orWhere(fn ($q) => $q->where('record_type', 'laboratory_result')->whereIn('record_id', LaboratoryResult::withTrashed()->whereIn('visit_id', clone $visits)->select('id')))
            ->orWhere(fn ($q) => $q->where('record_type', 'referral')->whereIn('record_id', Referral::withTrashed()->where('from_facility_id', $facility)->select('id'))));
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** The visit, test or referral in question. */
    public function record(): ?Model
    {
        return match ($this->record_type) {
            'patient' => $this->patient,
            'visit' => Visit::withTrashed()->find($this->record_id),
            'laboratory_result' => LaboratoryResult::withTrashed()->with('visit', 'test')->find($this->record_id),
            'referral' => Referral::withTrashed()->find($this->record_id),
        };
    }
}
