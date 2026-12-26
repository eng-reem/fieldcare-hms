<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class LaboratoryResult extends Model
{
    use Audited, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = ['collected_on' => 'date', 'result_on' => 'date'];

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(LaboratoryTest::class, 'laboratory_test_id');
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    /** Sensitive tests do not appear at all for staff without the extra permission. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->when(! $user->can('laboratory.sensitive'), fn ($q) => $q->whereHas('test', fn ($t) => $t->where('is_sensitive', false)));
    }

    /** The result as it is written: "<20", "12.5" or text. */
    public function getResultAttribute(): ?string
    {
        return $this->result_numeric !== null ? $this->result_operator.(float) $this->result_numeric : $this->result_text;
    }
}
