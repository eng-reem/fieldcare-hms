<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitDiagnosis extends Model
{
    protected $guarded = ['id'];

    public function diagnosis(): BelongsTo
    {
        return $this->belongsTo(Diagnosis::class)->withTrashed();
    }

    public function getLabelAttribute(): string
    {
        return $this->diagnosis?->label ?? (string) $this->documented_text;
    }
}
