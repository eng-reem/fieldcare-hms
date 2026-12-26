<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class MedicalHistory extends Model
{
    use Audited, SoftDeletes;

    protected $table = 'patient_medical_histories';

    protected $guarded = ['id'];

    protected $casts = ['onset_date' => 'date', 'is_current' => 'boolean'];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
