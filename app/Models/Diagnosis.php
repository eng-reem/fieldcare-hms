<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Diagnosis extends Model
{
    use Audited, BilingualName, SoftDeletes;

    protected $guarded = ['id'];

    public function icd10(): BelongsTo
    {
        return $this->belongsTo(Icd10Code::class, 'icd10_code_id');
    }

    public function visitDiagnoses(): HasMany
    {
        return $this->hasMany(VisitDiagnosis::class);
    }

    /** The code comes first, so typing it in a list finds the diagnosis. */
    public function getLabelAttribute(): string
    {
        return ($this->icd10 ? $this->icd10->code.' - ' : '').$this->name;
    }
}
